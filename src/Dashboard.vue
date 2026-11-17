<script setup>
import { ref, computed } from "vue";
const props = defineProps(["spaces", "records"]);
const view = ref("Mês");
const day = ref(new Date().toLocaleDateString("en-CA"));
const start = computed(() => {
  const d = new Date(day.value + "T12:00:00");
  if (view.value === "Mês") d.setDate(1);
  if (view.value === "Semana") d.setDate(d.getDate() - ((d.getDay() + 6) % 7));
  return d;
});
const dates = computed(() => {
  let count = 1;
  if (view.value === "Semana") count = 7;
  if (view.value === "Mês")
    count = new Date(
      start.value.getFullYear(),
      start.value.getMonth() + 1,
      0,
    ).getDate();
  const result = [];
  for (let i = 0; i < count; i++) {
    const d = new Date(start.value);
    d.setDate(d.getDate() + i);
    result.push(d.toLocaleDateString("en-CA"));
  }
  return result;
});
const periodRecords = computed(() =>
  props.records.filter((r) => dates.value.includes(r.date)),
);
const confirmed = computed(() =>
  periodRecords.value.filter((r) => r.status === "Confirmada"),
);
const occupied = computed(() => {
  let total = 0;
  for (const reservation of confirmed.value) {
    const end = reservation.endSlot || reservation.slot + 1;
    total += end - reservation.slot;
  }
  return total;
});
const rate = computed(() => {
  const available = props.spaces.length * dates.value.length * 6;
  if (available === 0) return 0;
  return Math.round((occupied.value / available) * 100);
});
const totals = computed(() => {
  const result = [];
  for (const space of props.spaces) {
    let total = 0;
    for (const reservation of confirmed.value) {
      if (reservation.space === space.id) total++;
    }
    result.push({
      id: space.id,
      name: space.name,
      capacity: space.capacity,
      image: space.image,
      total,
    });
  }
  return result;
});
const periods = computed(() => {
  const result = [
    { label: "Manhã", total: 0, color: "#3c8b2c" },
    { label: "Tarde", total: 0, color: "#287bb8" },
    { label: "Noite", total: 0, color: "#00877f" },
  ];
  for (const reservation of confirmed.value) {
    const index = periodIndex(reservation.slot);
    result[index].total++;
  }
  return result;
});
function periodIndex(slot) {
  if (slot < 2) return 0;
  if (slot < 5) return 1;
  return 2;
}
const ring = computed(() => {
  const amounts = [0, 0, 0];
  for (const r of confirmed.value) {
    for (let slot = r.slot; slot < (r.endSlot || r.slot + 1); slot++) {
      amounts[periodIndex(slot)]++;
    }
  }
  const capacity = Math.max(1, props.spaces.length * dates.value.length * 6);
  const morning = (amounts[0] / capacity) * 100;
  const afternoon = morning + (amounts[1] / capacity) * 100;
  const night = afternoon + (amounts[2] / capacity) * 100;
  return `conic-gradient(#3c8b2c 0% ${morning}%, #287bb8 ${morning}% ${afternoon}%, #00877f ${afternoon}% ${night}%, var(--input) ${night}% 100%)`;
});
const padding = computed(() =>
  view.value === "Mês" ? (start.value.getDay() + 6) % 7 : 0,
);
const max = computed(() =>
  Math.max(1, ...totals.value.map((s) => Math.max(s.capacity, s.total))),
);
const featured = computed(() =>
  [...totals.value].sort((a, b) => b.total - a.total).slice(0, 3),
);
function move(amount) {
  const d = new Date(start.value);
  if (view.value === "Mês") d.setMonth(d.getMonth() + amount);
  else d.setDate(d.getDate() + amount * (view.value === "Semana" ? 7 : 1));
  day.value = d.toLocaleDateString("en-CA");
}
function label(date) {
  return new Date(date + "T12:00:00").toLocaleDateString("pt-BR", {
    day: "numeric",
    month: "short",
  });
}
function title(id) {
  return props.spaces.find((s) => s.id === id)?.name;
}
</script>
<template>
  <section class="web-dashboard" aria-label="Dashboard de reservas">
    <div class="section-title">
      <div>
        <span class="eyebrow">ACOMPANHAMENTO DOS ESPAÇOS</span>
        <h2>Painel de utilização</h2>
      </div>
      <label
        >Período
        <input
          type="date"
          v-model="day"
          aria-label="Período dos indicadores"
          @change="day = day || new Date().toLocaleDateString('en-CA')"
      /></label>
    </div>
    <div class="kpi-grid">
      <article>
        <small>Espaços cadastrados</small><strong>{{ spaces.length }}</strong>
      </article>
      <article>
        <small>Total de reservas</small
        ><strong>{{ periodRecords.length }}</strong>
      </article>
      <article>
        <small>Taxa de ocupação</small><strong>{{ rate }}%</strong>
      </article>
      <article>
        <small>Pendentes</small
        ><strong>{{
          periodRecords.filter((r) => r.status === "Pendente").length
        }}</strong>
      </article>
    </div>
    <div class="chart-grid">
      <section class="management-panel">
        <h3>Utilização geral por espaço</h3>
        <p>Reservas confirmadas × capacidade de pessoas</p>
        <div class="chart-legend">
          <span>🟩 Reservas</span><span>🟦 Capacidade</span>
        </div>
        <div v-for="s in totals" :key="s.id" class="bar-row">
          <strong>{{ s.name }}</strong>
          <div
            role="img"
            :aria-label="`${s.name}: ${s.total} reservas e capacidade de ${s.capacity} pessoas`"
          >
            <div
              class="bar green-bar"
              :style="{ width: (s.total / max) * 100 + '%' }"
            ></div>
            <div
              class="bar blue-bar"
              :style="{ width: (s.capacity / max) * 100 + '%' }"
            ></div>
          </div>
          <small>{{ s.total }} / {{ s.capacity }}</small>
        </div>
      </section>
      <section class="management-panel">
        <h3>Ocupação por período</h3>
        <div
          class="donut"
          role="img"
          :aria-label="`Ocupação total: ${rate}%`"
          :style="{ background: ring }"
        >
          <div>
            <strong>{{ rate }}%</strong><small>Ocupação total</small>
          </div>
        </div>
        <p>Blocos confirmados / blocos disponíveis no período (08h–20h).</p>
        <div v-for="p in periods" :key="p.label" class="period-row">
          <span
            ><i
              class="period-dot"
              :style="{
                background: p.color,
              }"
            ></i
            >{{ p.label }}</span
          ><strong>{{ p.total }} reservas</strong>
        </div>
      </section>
      <section class="management-panel">
        <h3>Espaços em destaque</h3>
        <div v-for="s in featured" :key="s.id" class="highlight-row">
          <img :src="s.image" :alt="s.name" />
          <div>
            <strong>{{ s.name }}</strong>
            <p>{{ s.total }} reservas confirmadas</p>
          </div>
        </div>
      </section>
    </div>
    <section class="management-panel">
      <div class="section-title">
        <h2>Reservas recentes</h2>
        <div class="tabs">
          <button
            v-for="mode in ['Mês', 'Semana', 'Dia']"
            :key="mode"
            :aria-pressed="view === mode"
            :class="{ selected: view === mode }"
            @click="view = mode"
          >
            {{ mode }}
          </button>
        </div>
      </div>
      <div class="agenda-controls">
        <button
          class="secondary"
          @click="move(-1)"
          aria-label="Período anterior"
        >
          ←</button
        ><strong
          >{{ label(dates[0]) }} — {{ label(dates[dates.length - 1]) }}</strong
        ><button
          class="secondary"
          @click="move(1)"
          aria-label="Próximo período"
        >
          →
        </button>
      </div>
      <div class="month-agenda" :class="{ 'single-day': view === 'Dia' }">
        <article
          v-for="n in padding"
          :key="'blank-' + n"
          aria-hidden="true"
        ></article>
        <article v-for="d in dates" :key="d">
          <strong>{{ label(d) }}</strong>
          <div
            v-for="r in periodRecords.filter((r) => r.date === d)"
            :key="r.id"
            class="agenda-event"
          >
            <strong>{{ title(r.space) }}</strong><span
              >{{ 8 + r.slot * 2 }}h · {{ r.status }}</span
            ><small>{{ r.activity }}</small>
          </div>
        </article>
      </div>
      <p v-if="!periodRecords.length" class="feedback">
        Nenhuma reserva no período selecionado.
      </p>
    </section>
  </section>
</template>
