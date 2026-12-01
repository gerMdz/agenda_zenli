<script setup>
import { computed, ref, watch } from 'vue'

const props = defineProps({
  modelValue: { type: String, default: '' },
  permitirMedianoche: Boolean,
  required: Boolean,
  segundos: Boolean,
})
const emit = defineEmits(['update:modelValue'])

const horasBase = Array.from({ length: 24 }, (_, i) => String(i).padStart(2, '0'))
const horasDisponibles = computed(() => (props.permitirMedianoche ? [...horasBase, '24'] : horasBase))
const sesenta = Array.from({ length: 60 }, (_, i) => String(i).padStart(2, '0'))

const minutoPendiente = ref('')

const partes = computed(() => {
  const valor = (props.modelValue || '').trim()
  if (!valor) return { h: '', m: '', s: '' }
  const match = valor.match(/^(\d{2}):(\d{2})(?::(\d{2}))?$/)
  if (!match) return { h: '', m: '', s: '' }
  return { h: match[1], m: match[2], s: match[3] || '' }
})

const esMedianoche = computed(() => (props.modelValue || '').startsWith('24:'))
const horaActual = computed(() => (esMedianoche.value ? '24' : partes.value.h))
const minutoActual = computed(() => {
  if (esMedianoche.value) return '00'
  return partes.value.m || minutoPendiente.value
})
const segundoActual = computed(() => (esMedianoche.value ? '00' : (partes.value.s || '00')))
const mostrarSegundos = computed(() => props.segundos && !!partes.value.s && partes.value.s !== '00')

watch(() => props.modelValue, nuevo => {
  if (nuevo) minutoPendiente.value = ''
})

function emitir(h, m, s = '') {
  if (!h) {
    emit('update:modelValue', '')
    return
  }
  if (h === '24') {
    minutoPendiente.value = ''
    emit('update:modelValue', '24:00')
    return
  }
  const min = m || '00'
  const sufijo = props.segundos && s && s !== '00' ? `:${s}` : ''
  emit('update:modelValue', `${h}:${min}${sufijo}`)
}

function cambiarHora(evento) {
  const h = evento.target.value
  if (!h) {
    minutoPendiente.value = ''
    emit('update:modelValue', '')
    return
  }
  emitir(h, minutoActual.value || '00', partes.value.s)
}

function cambiarMinuto(evento) {
  const m = evento.target.value
  if (!horaActual.value) {
    minutoPendiente.value = m
    return
  }
  emitir(horaActual.value, m || '00', partes.value.s)
}

function cambiarSegundo(evento) {
  const s = evento.target.value
  if (!horaActual.value) return
  emitir(horaActual.value, minutoActual.value || '00', s)
}

function alternarMedianoche(evento) {
  minutoPendiente.value = ''
  emit('update:modelValue', evento.target.checked ? '24:00' : '')
}
</script>

<template>
  <span class="entrada-hora">
    <span class="reloj-24h" role="group" aria-label="Horario en formato 24 horas">
      <select class="selector-hora" aria-label="Hora (formato 24 horas)" :value="horaActual" :required="required && !esMedianoche" @change="cambiarHora">
        <option value="" disabled>HH</option>
        <option v-for="h in horasDisponibles" :key="h" :value="h">{{ h }}</option>
      </select>
      <span class="separador-hora" aria-hidden="true">:</span>
      <select class="selector-hora" aria-label="Minutos" :value="minutoActual" :required="required && !esMedianoche" :disabled="esMedianoche" @change="cambiarMinuto">
        <option value="" disabled>MM</option>
        <option v-for="m in sesenta" :key="m" :value="m">{{ m }}</option>
      </select>
      <template v-if="mostrarSegundos">
        <span class="separador-hora" aria-hidden="true">:</span>
        <select class="selector-hora" aria-label="Segundos" :value="segundoActual" :disabled="esMedianoche" @change="cambiarSegundo">
          <option v-for="s in sesenta" :key="s" :value="s">{{ s }}</option>
        </select>
      </template>
      <span class="sufijo-hs" aria-hidden="true">hs</span>
    </span>
    <span v-if="permitirMedianoche" class="medianoche">
      <input type="checkbox" aria-label="Hasta medianoche (24:00)" :checked="esMedianoche" @change="alternarMedianoche">
      Hasta medianoche (24:00)
    </span>
  </span>
</template>

<style scoped>
.entrada-hora { display: grid; gap: .3rem; }
.reloj-24h {
  display: inline-flex;
  align-items: center;
  gap: .22rem;
  font-variant-numeric: tabular-nums;
}
.selector-hora {
  min-width: 3.6rem;
  padding: .45rem .35rem;
  border: 1px solid #a4ad9f;
  border-radius: .35rem;
  background: #fffdf7;
  color: #15372a;
  font: inherit;
  font-variant-numeric: tabular-nums;
  cursor: pointer;
}
.selector-hora:disabled {
  opacity: .6;
  cursor: not-allowed;
}
.separador-hora {
  font-weight: 700;
  color: #254739;
}
.sufijo-hs {
  font-size: .82em;
  color: #53665c;
  margin-left: .1rem;
}
.medianoche { display: flex; align-items: center; gap: .3rem; font-size: .85em; }
</style>