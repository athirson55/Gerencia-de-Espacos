<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from "vue";
import * as api from "./api";
import { toRecord } from "./adapters";

const props = defineProps(["spaces", "records"]);

// ---- agora (tempo real): atualizado a cada 30 segundos
const live = ref(null);
const liveError = ref("");
let liveTimer = null;

async function loadLive() {
  try {
    const response = await api.dashboardRealtime();
    live.value = response.data;
    liveError.value = "";
  } catch (e) {
    liveError.value = api.errorMessage(e);
  }
}
onMounted(() => {
  loadLive();
  liveTimer = setInterval(loadLive, 30000);
});
onUnmounted(() => clearInterval(liveTimer));

const snapshot = computed(
  () =>
    live.value ?? {
      people_now: 0,
      capacity_total: 0,
      occupancy_rate: 0,
      spaces_total: 0,
      spaces_in_use: 0,
      pending_requests: 0,
      spaces: [],
    },
);
const rate = computed(() => Math.round(snapshot.value.occupancy_rate));
const spacesFree = computed(
  () => snapshot.value.spaces_total - snapshot.value.spaces_in_use,
);
const updatedAt = computed(() =>
  live.value
    ? new Date(live.value.as_of).toLocaleTimeString("pt-BR", {
        hour: "2-digit",
        minute: "2-digit",
      })
    : "—",
);
const inUse = computed(() => snapshot.value.spaces.filter((s) => s.in_use));
const nextUp = computed(() =>
  snapshot.value.spaces
    .filter((s) => s.next)
    .sort((a, b) =>
      (a.next.date + a.next.start_time).localeCompare(
        b.next.date + b.next.start_time,
      ),
    )
    .slice(0, 3),
);
const max = computed(() =>
  Math.max(1, ...snapshot.value.spaces.map((s) => s.capacity)),
);
const ring = computed(
  () =>
    `conic-gradient(var(--cresendo-lilac) 0% ${rate.value}%, var(--input) ${rate.value}% 100%)`,
);

const today = () => new Date().toLocaleDateString("en-CA");
function imageOf(id) {
  return props.spaces.find((s) => s.id === id)?.image;
}
function whenLabel(next) {
  const day =
    next.date === today()
      ? "Hoje"
      : next.date.split("-").reverse().slice(0, 2).join("/");
  return `${day} · ${next.start_time}`;
}

// ---- reservas do período (calendário Mês/Semana/Dia)
const view = ref("Mês");
const day = ref(today());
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
const padding = computed(() =>
  view.value === "Mês" ? (start.value.getDay() + 6) % 7 : 0,
);

const periodRecords = ref([]);
const periodError = ref("");
let requestId = 0;

async function loadPeriod() {
  const current = ++requestId;
  const from = dates.value[0];
  const to = dates.value[dates.value.length - 1];
  try {
    const recent = await api.recentBookings({ from, to, per_page: 200, page: 1 });
    if (current !== requestId) return;
    const remaining = await Promise.all(
      Array.from({ length: Math.max(0, recent.meta.last_page - 1) }, (_, index) =>
        api.recentBookings({ from, to, per_page: 200, page: index + 2 }),
      ),
    );
    if (current !== requestId) return;
    periodRecords.value = [...recent.data, ...remaining.flatMap((page) => page.data)].map((b) => toRecord(b));
    periodError.value = "";
  } catch (e) {
    if (current === requestId) periodError.value = api.errorMessage(e);
  }
}
watch(
  () => dates.value[0] + "|" + dates.value[dates.value.length - 1],
  loadPeriod,
  { immediate: true },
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
        <span class="eyebrow">ACOMPANHAMENTO EM TEMPO REAL</span>
        <h2>Painel de utilização</h2>
        <small>Atualizado às {{ updatedAt }}</small>
      </div>
      <button class="secondary" @click="loadLive">Atualizar agora</button>
    </div>
    <p v-if="liveError" class="error" role="alert">{{ liveError }}</p>
    <p v-if="!live && !liveError" class="feedback" role="status">Carregando indicadores…</p>
    <p v-else-if="!live" class="feedback" role="status">Os indicadores não estão disponíveis enquanto a API não responder.</p>
    <div v-if="live" class="kpi-grid">
      <article>
        <small>Espaços em uso agora</small
        ><strong
          >{{ snapshot.spaces_in_use }}
          <em>de {{ snapshot.spaces_total }}</em></strong
        >
      </article>
      <article>
        <small>Pessoas previstas agora</small
        ><strong>{{ snapshot.people_now }}</strong
        ><small>de {{ snapshot.capacity_total }} lugares</small>
      </article>
      <article>
        <small>Ocupação agora</small><strong>{{ rate }}%</strong>
      </article>
      <article>
        <small>Solicitações pendentes</small
        ><strong>{{ snapshot.pending_requests }}</strong>
      </article>
    </div>
    <div v-if="live" class="chart-grid">
      <section class="management-panel">
        <h3>Pessoas por espaço agora</h3>
        <p>Pessoas previstas na reserva em andamento × capacidade do espaço</p>
        <div class="chart-legend">
          <span>🟩 Pessoas agora</span><span>🟦 Capacidade</span>
        </div>
        <div v-for="s in snapshot.spaces" :key="s.id" class="bar-row">
          <strong>{{ s.name }}</strong>
          <div
            role="img"
            :aria-label="`${s.name}: ${s.people_now} de ${s.capacity} pessoas agora`"
          >
            <div
              class="bar green-bar"
              :style="{ width: (s.people_now / max) * 100 + '%' }"
            ></div>
            <div
              class="bar blue-bar"
              :style="{ width: (s.capacity / max) * 100 + '%' }"
            ></div>
          </div>
          <small>{{ s.people_now }} / {{ s.capacity }}</small>
        </div>
        <p v-if="!snapshot.spaces.length">Nenhum espaço cadastrado.</p>
      </section>
      <section class="management-panel">
        <h3>Ocupação agora</h3>
        <div
          class="donut"
          role="img"
          :aria-label="`Ocupação agora: ${rate}%`"
          :style="{ background: ring }"
        >
          <div>
            <strong>{{ rate }}%</strong><small>Ocupação agora</small>
          </div>
        </div>
        <p>
          Pessoas previstas nas reservas em andamento / capacidade total dos
          espaços.
        </p>
        <div class="period-row">
          <span
            ><i class="period-dot" style="background: var(--cresendo-leaf-deep)"></i>Espaços em
            uso</span
          ><strong>{{ snapshot.spaces_in_use }}</strong>
        </div>
        <div class="period-row">
          <span
            ><i class="period-dot" style="background: #287bb8"></i>Espaços
            livres</span
          ><strong>{{ spacesFree }}</strong>
        </div>
        <div class="period-row">
          <span
            ><i class="period-dot" style="background: #00877f"></i>Pessoas
            previstas</span
          ><strong>{{ snapshot.people_now }} / {{ snapshot.capacity_total }}</strong>
        </div>
      </section>
      <section class="management-panel">
        <h3>Em uso agora</h3>
        <div v-for="s in inUse" :key="s.id" class="highlight-row">
          <img :src="imageOf(s.id)" :alt="s.name" />
          <div>
            <strong>{{ s.name }}</strong>
            <p>{{ s.current.activity }} · até {{ s.current.end_time }}</p>
            <p>
              {{ s.people_now }} de {{ s.capacity }} pessoas ({{
                s.occupancy_rate
              }}%)
            </p>
          </div>
        </div>
        <p v-if="!inUse.length">Nenhum espaço em uso neste momento.</p>
        <h3 v-if="nextUp.length">Próximas reservas</h3>
        <div v-for="s in nextUp" :key="'next-' + s.id" class="highlight-row">
          <img :src="imageOf(s.id)" :alt="s.name" />
          <div>
            <strong>{{ s.name }}</strong>
            <p>{{ whenLabel(s.next) }} · {{ s.next.activity }}</p>
            <p>{{ s.next.attendees ?? "—" }} pessoas previstas</p>
          </div>
        </div>
      </section>
    </div>
    <section class="management-panel">
      <div class="section-title">
        <h2>Reservas do período</h2>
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
      <p v-if="periodError" class="error" role="alert">{{ periodError }}</p>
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
      <label
        >Data de referência
        <input
          type="date"
          v-model="day"
          aria-label="Data de referência do calendário"
          @change="day = day || new Date().toLocaleDateString('en-CA')"
      /></label>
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
            :class="{
              'is-pending': r.status === 'Pendente',
              'is-cancelled': r.status === 'Cancelada' || r.status === 'Recusada',
            }"
          >
            <strong>{{ title(r.space) }}</strong
            ><span>{{ r.startTime }} · {{ r.status }}</span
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
