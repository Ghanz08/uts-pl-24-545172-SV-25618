<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\IdeaMilestoneResource;
use App\Models\IdeaMilestone;
use App\Models\ProjectIdea;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Small, checkable steps of one idea (docs/langkah/PRD.md, docs/langkah/openapi.yaml).
 */
class IdeaMilestoneController extends Controller
{
    public function index(Request $request, int $id): AnonymousResourceCollection
    {
        return IdeaMilestoneResource::collection($this->findOwnedIdea($request, $id)->milestones);
    }

    public function store(Request $request, int $id): JsonResponse
    {
        // Ownership before validation: otherwise the unique rule would tell a stranger
        // which step titles exist in someone else's idea (422 instead of 404).
        $idea = $this->findOwnedIdea($request, $id);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120',
                Rule::unique('idea_milestones')->where('project_idea_id', $idea->id)],
        ]);

        if (! in_array($idea->status, ProjectIdea::OPEN_STATUSES, true)) {
            throw ValidationException::withMessages([
                'title' => 'Ide yang sudah shipped atau shelved tidak bisa ditambah langkah baru.',
            ]);
        }

        try {
            $milestone = DB::transaction(function () use ($idea, $data) {
                $this->ensureRoomForOpenStep($idea, 'title');

                return $idea->milestones()->create($data);
            });
        } catch (UniqueConstraintViolationException) {
            // Two identical requests at once: both passed the unique rule, the DB index stopped one.
            throw ValidationException::withMessages(['title' => 'Judul langkah ini sudah ada di ide ini.']);
        }

        Log::info('idea_milestone.created', [
            'user_id' => $request->user()->id,
            'idea_id' => $idea->id,
            'milestone_id' => $milestone->id,
        ]);

        return (new IdeaMilestoneResource($milestone))
            ->additional(['message' => 'Langkah ditambahkan'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, int $id, int $milestoneId): IdeaMilestoneResource
    {
        $idea = $this->findOwnedIdea($request, $id);
        $milestone = $idea->milestones()->findOrFail($milestoneId);
        $request->validate(['is_done' => ['required', 'boolean']]);
        $isDone = $request->boolean('is_done');

        DB::transaction(function () use ($idea, $milestone, $isDone) {
            if (! $isDone && $milestone->isDone()) {
                $this->ensureRoomForOpenStep($idea, 'is_done'); // reopening counts against the limit too
            }
            // Ticking an already-done step keeps the original time.
            $milestone->update(['done_at' => $isDone ? ($milestone->done_at ?? now()) : null]);
        });

        Log::info('idea_milestone.updated', [
            'user_id' => $request->user()->id,
            'idea_id' => $idea->id,
            'milestone_id' => $milestone->id,
            'is_done' => $isDone,
        ]);

        return (new IdeaMilestoneResource($milestone))->additional(['message' => 'Langkah diperbarui']);
    }

    /**
     * Business rule: at most IdeaMilestone::MAX_OPEN unfinished steps per idea. The database
     * cannot express "count other rows", so lock the idea row first: two requests for the same
     * idea then wait for each other instead of both seeing 4 open steps and both inserting.
     */
    private function ensureRoomForOpenStep(ProjectIdea $idea, string $field): void
    {
        ProjectIdea::whereKey($idea->id)->lockForUpdate()->first();

        if ($idea->milestones()->whereNull('done_at')->count() >= IdeaMilestone::MAX_OPEN) {
            throw ValidationException::withMessages([
                $field => 'Selesaikan dulu salah satu langkah; maksimal '.IdeaMilestone::MAX_OPEN.' langkah yang belum selesai.',
            ]);
        }
    }

    /** Another user's idea answers 404, as if it does not exist. */
    private function findOwnedIdea(Request $request, int $id): ProjectIdea
    {
        return $request->user()->projectIdeas()->findOrFail($id);
    }
}
