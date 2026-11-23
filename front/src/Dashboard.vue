<script setup>
import { ref, computed, watch } from "vue";
import * as api from "./api";
import { toRecord } from "./adapters";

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

// ---- números e reservas do período, vindos da API (o gestor vê tudo; o responsável, só os seus espaços)
const metrics = ref(null);
const periodRecords = ref([]);
const loadError = ref("");
let requestId = 0;

async function load() {
  const current = ++requestId;
  const from = dates.value[0];
  const to = dates.value[dates.value.length - 1];
  try {
    const [summary, recent] = await Promise.all([
      api.dashboardMetrics({ from, to, limit: 3 }),
      api.recentBookings({ from, to, per_page: 200 }),
    ]);
    if (current !== requestId) return; // o usuário já trocou de período
    metrics.value = summary.data;
    periodRecords.value = recent.data.map((b) => toRecord(b));
    loadError.value = "";
  } catch (e) {
    if (current === requestId) loadError.value = api.errorMessage(e);
  }
}
watch(
  () => dates.value[0] + "|" + dates.value[dates.value.length - 1],
  load,
  { immediate: true },
);

const totalCount = computed(() => metrics.value?.total_bookings?.value ?? 0);
const pendingCount = computed(() => metrics.value?.pending_requests?.value ?? 0);
const rate = computed(() => Math.round(metrics.value?.occupancy_rate?.value ?? 0));

function trend(change, unit = "%") {
  if (change === null || change === undefined) return "";
  const arrow = change > 0 ? "↑" : change < 0 ? "↓" : "•";
  return `${arrow} ${Math.abs(change)}${unit} vs. período anterior`;
}

const totals = computed(() => {
  const byId = new Map((metrics.value?.spaces ?? []).map((s) => [s.id, s]));
  return props.spaces.map((space) => ({
    id: space.id,
    name: space.name,
    capacity: space.capacity,
    image: space.image,
    total: byId.get(space.id)?.bookings ?? 0,
  }));
});
const periods = computed(() => {
  const shifts = metrics.value?.occupancy_by_shift ?? {};
  return [
    { label: "Manhã", total: shifts.manha ?? 0, color: "#3c8b2c" },
    { label: "Tarde", total: shifts.tarde ?? 0, color: "#287bb8" },
    { label: "Noite", total: shifts.noite ?? 0, color: "#00877f" },
  ];
});
const ring = computed(
  () =>
    `conic-gradient(#3c8b2c 0% ${rate.value}%, var(--input) ${rate.value}% 100%)`,
);
const padding = computed(() =>
  view.value === "Mês" ? (start.value.getDay() + 6) % 7 : 0,
);
const max = computed(() =>
  Math.max(1, ...totals.value.map((s) => Math.max(s.capacity, s.total))),
);
const featured = computed(() =>
  (metrics.value?.featured_spaces ?? []).map((f) => ({
    id: f.id,
    name: f.name,
    total: f.bookings,
    rate: f.occupancy_rate,
    image: props.spaces.find((s) => s.id === f.id)?.image,
  })),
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
    <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
    <div class="kpi-grid">
      <article>
        <small>Espaços cadastrados</small><strong>{{ spaces.length }}</strong>
      </article>
      <article>
        <small>Total de reservas</small><strong>{{ totalCount }}</strong
        ><small>{{ trend(metrics?.total_bookings?.change_percent) }}</small>
      </article>
      <article>
        <small>Taxa de ocupação</small><strong>{{ rate }}%</strong
        ><small>{{ trend(metrics?.occupancy_rate?.change_points, " p.p.") }}</small>
      </article>
      <article>
        <small>Pendentes</small><strong>{{ pendingCount }}</strong
        ><small>{{ trend(metrics?.pending_requests?.change_percent) }}</small>
      </article>
    </div>
    <div class="chart-grid">
      <section class="management-panel">
        <h3>Utilização geral por espaço</h3>
        <p>Reservas no período × capacidade de pessoas</p>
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
        <p>Horas reservadas / horas em que os espaços funcionam no período.</p>
        <div v-for="p in periods" :key="p.label" class="period-row">
          <span
            ><i
              class="period-dot"
              :style="{
                background: p.color,
              }"
            ></i
            >{{ p.label }}</span
          ><strong>{{ p.total }}%</strong>
        </div>
      </section>
      <section class="management-panel">
        <h3>Espaços em destaque</h3>
        <div v-for="s in featured" :key="s.id" class="highlight-row">
          <img :src="s.image" :alt="s.name" />
          <div>
            <strong>{{ s.name }}</strong>
            <p>{{ s.total }} reservas · {{ s.rate }}% de ocupação</p>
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
              >{{ r.startTime }} · {{ r.status }}</span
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