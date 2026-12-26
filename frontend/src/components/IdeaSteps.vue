<script setup>
import { computed, ref } from 'vue'
import { milestonesApi } from '../api/ideas'

// "Langkah kecil" of one idea (docs/langkah/PRD.md). Loaded only when the panel is opened.
const props = defineProps({ idea: { type: Object, required: true } })

const open = ref(false)
const loaded = ref(false)
const steps = ref([])
const newTitle = ref('')
const error = ref('')
const busy = ref(false)

// Before the panel is opened the counters come from the idea list (milestones_total/open);
// once loaded, the live list is the source so ticks show up immediately.
const total = computed(() => (loaded.value ? steps.value.length : props.idea.milestones_total ?? 0))
const doneCount = computed(() =>
  loaded.value ? steps.value.filter((s) => s.is_done).length : total.value - (props.idea.milestones_open ?? 0),
)
const closed = computed(() => ['shipped', 'shelved'].includes(props.idea.status))

// Show the API's own 422 message (limit of 5, duplicate title, closed idea) next to the input.
function messageOf(err) {
  const errors = err.response?.data?.errors
  return (errors && Object.values(errors)[0]?.[0]) || err.response?.data?.message || 'Gagal menyimpan langkah.'
}

async function toggle() {
  open.value = !open.value
  if (open.value) {
    steps.value = await milestonesApi.list(props.idea.id)
    loaded.value = true
  }
}

async function add() {
  const title = newTitle.value.trim()
  if (!title || busy.value) return
  busy.value = true
  error.value = ''
  try {
    steps.value.push(await milestonesApi.create(props.idea.id, title))
    // On a slow connection the user may already be typing the next step: keep that text.
    if (newTitle.value.trim() === title) newTitle.value = ''
  } catch (err) {
    error.value = messageOf(err)
  } finally {
    busy.value = false
  }
}

async function setDone(step, isDone) {
  error.value = ''
  try {
    Object.assign(step, await milestonesApi.update(props.idea.id, step.id, isDone))
  } catch (err) {
    error.value = messageOf(err) // the checkbox snaps back because `step` was not changed
  }
}
</script>

<template>
  <section class="steps">
    <button class="steps-toggle" :aria-expanded="open" @click="toggle">
      👣 Langkah <span v-if="total">· {{ doneCount }}/{{ total }} selesai</span>
      <span aria-hidden="true">{{ open ? '▴' : '▾' }}</span>
    </button>

    <div v-if="open" class="steps-body">
      <ul v-if="steps.length" class="steps-list">
        <li v-for="step in steps" :key="step.id" :class="{ done: step.is_done }">
          <label>
            <input type="checkbox" :checked="step.is_done" @change="setDone(step, $event.target.checked)" />
            {{ step.title }}
          </label>
        </li>
      </ul>
      <p v-else class="steps-empty">Belum ada langkah. Pecah ide ini jadi langkah kecil!</p>

      <form v-if="!closed" class="steps-add" @submit.prevent="add">
        <input v-model="newTitle" maxlength="120" placeholder="Langkah berikutnya…" aria-label="Judul langkah baru" />
        <button class="btn btn-ghost" :disabled="busy">Tambah</button>
      </form>
      <p v-else class="steps-empty">Ide ini sudah {{ idea.status }}, tidak bisa ditambah langkah.</p>
      <p v-if="error" class="field-error" role="alert">{{ error }}</p>
    </div>
  </section>
</template>
