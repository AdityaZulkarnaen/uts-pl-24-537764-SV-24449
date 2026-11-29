<script setup>
import { computed, reactive, ref, watch } from 'vue'
import api from '../lib/api'

const MAX_DAYS = 7

const props = defineProps({
  open: { type: Boolean, default: false },
  item: { type: Object, default: null },
})

const emit = defineEmits(['close', 'saved'])

const dialog = ref(null)
const saving = ref(false)
const errors = ref({})
const failure = ref('')

// Tanggal lokal (bukan UTC) dalam format YYYY-MM-DD.
function localDate(offsetDays = 0) {
  const date = new Date()
  date.setDate(date.getDate() + offsetDays)
  const pad = (n) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

const minDate = computed(() => localDate(0))
const maxDate = computed(() => localDate(MAX_DAYS))

const form = reactive({ borrower_name: '', borrower_nim: '', quantity: 1, due_date: '' })

watch(
  () => props.open,
  (open) => {
    if (open) {
      Object.assign(form, { borrower_name: '', borrower_nim: '', quantity: 1, due_date: localDate(3) })
      errors.value = {}
      failure.value = ''
      dialog.value?.showModal()
    } else {
      dialog.value?.close()
    }
  },
)

async function submit() {
  saving.value = true
  errors.value = {}
  failure.value = ''

  try {
    const { data } = await api.post('/loans', { item_id: props.item.id, ...form })
    emit('saved', data)
  } catch (error) {
    if (error.response?.status === 422) {
      errors.value = error.response.data.errors ?? {}
    } else {
      failure.value = 'Gagal mencatat peminjaman. Coba lagi.'
    }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <dialog ref="dialog" class="dialog" @cancel.prevent="emit('close')">
    <form v-if="item" novalidate @submit.prevent="submit">
      <header class="dialog-header">
        <h2>Pinjam {{ item.name }}</h2>
        <button class="btn btn-ghost" type="button" aria-label="Tutup" @click="emit('close')">✕</button>
      </header>

      <p class="muted">
        <code>{{ item.code }}</code> · tersedia {{ item.available }} dari {{ item.quantity }} unit
      </p>

      <p v-if="failure" class="alert">{{ failure }}</p>
      <p v-if="errors.item_id" class="alert">{{ errors.item_id[0] }}</p>

      <div class="form-grid">
        <label class="field">
          <span>Nama peminjam</span>
          <input v-model.trim="form.borrower_name" placeholder="Budi Santoso" />
          <small v-if="errors.borrower_name" class="error">{{ errors.borrower_name[0] }}</small>
        </label>

        <label class="field">
          <span>NIM</span>
          <input v-model.trim="form.borrower_nim" placeholder="24/123456/SV/20001" />
          <small v-if="errors.borrower_nim" class="error">{{ errors.borrower_nim[0] }}</small>
        </label>

        <label class="field">
          <span>Jumlah</span>
          <input v-model.number="form.quantity" type="number" min="1" />
          <small v-if="errors.quantity" class="error">{{ errors.quantity[0] }}</small>
        </label>

        <label class="field">
          <span>Batas kembali</span>
          <input v-model="form.due_date" type="date" :min="minDate" :max="maxDate" />
          <small v-if="errors.due_date" class="error">{{ errors.due_date[0] }}</small>
        </label>
      </div>

      <footer class="dialog-footer">
        <button class="btn" type="button" @click="emit('close')">Batal</button>
        <button class="btn btn-primary" type="submit" :disabled="saving">
          {{ saving ? 'Menyimpan...' : 'Pinjamkan' }}
        </button>
      </footer>
    </form>
  </dialog>
</template>
