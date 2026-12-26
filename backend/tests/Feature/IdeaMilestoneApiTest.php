<?php

namespace Tests\Feature;

use App\Models\ProjectIdea;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Acceptance criteria of docs/langkah/PRD.md ("Langkah kecil per ide").
 * Written before the endpoint exists (plan.md step 2); not edited afterwards.
 */
class IdeaMilestoneApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ProjectIdea $idea;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->idea = ProjectIdea::factory()->for($this->user)->create(['status' => 'brewing']);
        Sanctum::actingAs($this->user);
    }

    private function url(?ProjectIdea $idea = null): string
    {
        return '/api/project-ideas/'.($idea ?? $this->idea)->id.'/milestones';
    }

    private function addOpenSteps(int $count, ?ProjectIdea $idea = null): void
    {
        for ($i = 1; $i <= $count; $i++) {
            ($idea ?? $this->idea)->milestones()->create(['title' => "Langkah {$i}"]);
        }
    }

    // AC 1
    public function test_owner_can_add_a_step_and_see_it_in_the_list(): void
    {
        $this->postJson($this->url(), ['title' => 'Bikin repo'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Bikin repo')
            ->assertJsonPath('data.is_done', false)
            ->assertJsonPath('data.done_at', null);

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Bikin repo');
    }

    // AC 2: business rule, at most 5 unfinished steps; finished ones do not count
    public function test_sixth_open_step_is_rejected_but_finished_steps_do_not_count(): void
    {
        $this->addOpenSteps(5);

        $this->postJson($this->url(), ['title' => 'Langkah 6'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
        $this->assertSame(5, $this->idea->milestones()->count());

        $first = $this->idea->milestones()->first();
        $this->patchJson($this->url().'/'.$first->id, ['is_done' => true])->assertOk();

        $this->postJson($this->url(), ['title' => 'Langkah 6'])->assertCreated();
    }

    // AC 3: the same limit applies when a finished step is opened again
    public function test_reopening_a_step_is_rejected_when_five_are_already_open(): void
    {
        $done = $this->idea->milestones()->create(['title' => 'Sudah beres', 'done_at' => now()]);
        $this->addOpenSteps(5);

        $this->patchJson($this->url().'/'.$done->id, ['is_done' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_done');
        $this->assertNotNull($done->fresh()->done_at);
    }

    // AC 4: shipped or shelved ideas take no new steps, old steps can still be ticked
    public function test_closed_idea_rejects_new_steps_but_old_steps_can_be_ticked(): void
    {
        foreach (['shipped', 'shelved'] as $status) {
            $idea = ProjectIdea::factory()->for($this->user)->create(['status' => $status]);
            $old = $idea->milestones()->create(['title' => 'Langkah lama']);

            $this->postJson($this->url($idea), ['title' => 'Langkah baru'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('title');

            $this->patchJson($this->url($idea).'/'.$old->id, ['is_done' => true])
                ->assertOk()
                ->assertJsonPath('data.is_done', true);
        }
    }

    // AC 5: duplicate title in the same idea is a 422 (not a 500); other ideas are separate
    public function test_duplicate_title_is_rejected_only_within_the_same_idea(): void
    {
        $this->postJson($this->url(), ['title' => 'Desain tabel'])->assertCreated();

        $this->postJson($this->url(), ['title' => 'Desain tabel'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');

        $other = ProjectIdea::factory()->for($this->user)->create(['status' => 'spark']);
        $this->postJson($this->url($other), ['title' => 'Desain tabel'])->assertCreated();
    }

    public function test_title_is_required_and_at_most_120_characters(): void
    {
        $this->postJson($this->url(), ['title' => ''])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->postJson($this->url(), ['title' => str_repeat('a', 121)])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->postJson($this->url(), ['title' => str_repeat('a', 120)])->assertCreated();
    }

    // AC 6: another user's idea looks like it does not exist; no token is 401
    public function test_steps_of_someone_elses_idea_answer_404_and_no_token_answers_401(): void
    {
        $foreign = ProjectIdea::factory()->create();
        $foreignStep = $foreign->milestones()->create(['title' => 'Rahasia']);

        $this->getJson($this->url($foreign))->assertNotFound();
        $this->postJson($this->url($foreign), ['title' => 'Nyusup'])->assertNotFound();
        $this->patchJson($this->url($foreign).'/'.$foreignStep->id, ['is_done' => true])->assertNotFound();
        // a step id from another idea cannot be reached through my own idea either
        $this->patchJson($this->url().'/'.$foreignStep->id, ['is_done' => true])->assertNotFound();
        $this->assertNull($foreignStep->fresh()->done_at);

        $this->app['auth']->forgetGuards();
        $this->getJson($this->url())->assertUnauthorized();
    }

    // AC 7: ticking stores the time, unticking clears it
    public function test_ticking_sets_done_at_and_unticking_clears_it(): void
    {
        $this->freezeTime();
        $step = $this->idea->milestones()->create(['title' => 'Bikin repo']);

        $this->patchJson($this->url().'/'.$step->id, ['is_done' => true])
            ->assertOk()
            ->assertJsonPath('data.is_done', true)
            ->assertJsonPath('data.done_at', now()->toIso8601String());

        $this->patchJson($this->url().'/'.$step->id, ['is_done' => false])
            ->assertOk()
            ->assertJsonPath('data.is_done', false)
            ->assertJsonPath('data.done_at', null);

        $this->patchJson($this->url().'/'.$step->id, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_done');
    }
}
