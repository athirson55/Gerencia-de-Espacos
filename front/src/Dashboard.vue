<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from "vue";
import * as api from "./api";
import { toRecord } from "./adapters";

const props = defineProps({ spaces: Array, records: Array, canRoomDetails: { type: Boolean, default: true }, canBookingCalendar: { type: Boolean, default: true } });

const localISO = (date) => {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${year}-${month}-${day}`;
};
const periodFrom = ref(localISO(new Date(new Date().getFullYear(), new Date().getMonth(), 1)));
const periodTo = ref(localISO(new Date()));
const roomCards = ref([]);
const roomCardsError = ref("");
const selectedRoomId = ref(null);
const roomTab = ref("overview");
const roomView = ref("Mês");
const roomDate = ref(localISO(new Date()));
const roomSearch = ref("");
const roomStatus = ref("");
const roomPage = ref(1);
const roomDetail = ref(null);
const selectedBooking = ref(null);
const roomDetailError = ref("");
const roomLoading = ref(false);
let roomRequest = 0;

const roomRange = computed(() => {
  const selected = new Date(`${roomDate.value}T12:00:00`);
  const from = new Date(selected);
  const to = new Date(selected);
  if (roomView.value === "Mês") {
    from.setDate(1);
    to.setMonth(to.getMonth() + 1, 0);
  } else if (roomView.value === "Semana") {
    from.setDate(from.getDate() - ((from.getDay() + 6) % 7));
    to.setTime(from.getTime());
    to.setDate(from.getDate() + 6);
  }
  return { from: localISO(from), to: localISO(to) };
});
const roomCalendarDates = computed(() => {
  const dates = [];
  const start = new Date(`${roomRange.value.from}T12:00:00`);
  const finish = new Date(`${roomRange.value.to}T12:00:00`);
  while (start <= finish) {
    dates.push(localISO(start));
    start.setDate(start.getDate() + 1);
  }
  return dates;
});
const roomPadding = computed(() => roomView.value === "Mês"
  ? (new Date(`${roomRange.value.from}T12:00:00`).getDay() + 6) % 7
  : 0);

async function loadRoomCards() {
  if (!periodFrom.value || !periodTo.value || periodTo.value < periodFrom.value) return;
  try {
    const response = await api.dashboardRooms({ from: periodFrom.value, to: periodTo.value });
    roomCards.value = response.data;
    roomCardsError.value = "";
  } catch (error) {
    roomCardsError.value = api.errorMessage(error);
  }
}

async function loadRoomDetail() {
  if (!selectedRoomId.value || !props.canRoomDetails) return;
  const request = ++roomRequest;
  roomLoading.value = true;
  const params = {
    from: periodFrom.value,
    to: periodTo.value,
    agenda_date: roomDate.value,
    page: roomPage.value,
    per_page: 100,
  };
  if (roomTab.value === "agenda") {
    params.agenda_from = roomRange.value.from;
    params.agenda_to = roomRange.value.to;
  }
  if (roomSearch.value.trim()) params.search = roomSearch.value.trim();
  if (roomStatus.value) params.status = roomStatus.value;
  try {
    const response = await api.roomManagement(selectedRoomId.value, params);
    if (request !== roomRequest) return;
    roomDetail.value = response.data;
    roomDetailError.value = "";
  } catch (error) {
    if (request === roomRequest) roomDetailError.value = api.errorMessage(error);
  } finally {
    if (request === roomRequest) roomLoading.value = false;
  }
}

function openRoom(id) {
  selectedRoomId.value = id;
  roomTab.value = "overview";
  roomView.value = "Mês";
  roomDate.value = localISO(new Date());
  roomPage.value = 1;
  roomSearch.value = "";
  roomStatus.value = "";
  roomDetail.value = null;
  selectedBooking.value = null;
  loadRoomDetail();
}

function closeRoom() {
  selectedRoomId.value = null;
  roomDetail.value = null;
  roomRequest++;
}

function moveRoomPeriod(amount) {
  const date = new Date(`${roomDate.value}T12:00:00`);
  if (roomView.value === "Mês") date.setMonth(date.getMonth() + amount);
  else date.setDate(date.getDate() + amount * (roomView.value === "Semana" ? 7 : 1));
  roomDate.value = localISO(date);
}

watch([periodFrom, periodTo], () => {
  loadRoomCards();
  roomPage.value = 1;
  loadRoomDetail();
}, { immediate: true });
watch([roomDate, roomView, roomSearch, roomStatus, roomTab], () => {
  roomPage.value = 1;
  loadRoomDetail();
});
watch(roomPage, loadRoomDetail);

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
  if (!props.canBookingCalendar) return;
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
function roomImage(room) {
  return room.photo_url || props.spaces.find((space) => space.id === room.id)?.image;
}
function roomStatusLabel(status) {
  return ({ em_uso: "Em uso", livre: "Livre", fora_de_funcionamento: "Fora do horário", inativa: "Inativa", configuracao_pendente: "Configuração pendente" })[status] || status;
}
function roomAccent(room) {
  if (room.name === "Sala Ninho") return "var(--cresendo-lilac)";
  if (room.name === "Sala Florecer") return "var(--cresendo-green)";
  if (room.name === "Sala Aurora") return "var(--cresendo-peach)";
  return "var(--cresendo-yellow)";
}
function roomDateLabel(value) {
  return new Date(`${value}T12:00:00`).toLocaleDateString("pt-BR", { day: "2-digit", month: "short", year: "numeric" });
}
</script>
<template>
  <section v-if="selectedRoomId" class="web-dashboard room-detail-page" aria-label="Detalhes da sala">
    <div class="section-title room-detail-heading">
      <div>
        <span class="eyebrow">GESTÃO DO AMBIENTE</span>
        <h2>{{ roomDetail?.space.name || "Sala" }}</h2>
        <p v-if="roomDetail?.space.description">{{ roomDetail.space.description }}</p>
      </div>
      <button class="secondary" @click="closeRoom">Voltar ao dashboard</button>
    </div>
    <p v-if="roomDetailError" class="error" role="alert">{{ roomDetailError }}</p>
    <p v-if="roomLoading && !roomDetail" class="feedback" role="status">Carregando os dados autorizados desta sala…</p>
    <template v-if="roomDetail">
      <div class="room-detail-facts">
        <span class="space-status" :class="{ pending: !roomDetail.space.is_configured, inactive: !roomDetail.space.is_active }">{{ roomDetail.space.is_configured ? (roomDetail.space.is_active ? "Ativa" : "Inativa") : "Configuração pendente" }}</span>
        <span><strong>Capacidade:</strong> {{ roomDetail.space.capacity ?? "A configurar" }}</span>
        <span><strong>Responsável:</strong> {{ roomDetail.space.responsible?.name || "A configurar" }}</span>
        <span><strong>Funcionamento:</strong> {{ roomDetail.space.opens_at || "—" }}–{{ roomDetail.space.closes_at || "—" }}</span>
        <span><strong>Equipamentos:</strong> {{ roomDetail.space.amenities.length ? roomDetail.space.amenities.join(", ") : "Nenhum cadastrado" }}</span>
      </div>
      <div class="kpi-grid room-kpis">
        <article><small>Reservas no período</small><strong>{{ roomDetail.summary.total }}</strong></article>
        <article><small>Pessoas distintas</small><strong>{{ roomDetail.summary.distinct_people }}</strong><small>Solicitantes únicos, sem duplicar reservas</small></article>
        <article><small>Pendentes · Confirmadas</small><strong>{{ roomDetail.summary.by_status.pendente }} · {{ roomDetail.summary.by_status.confirmada }}</strong></article>
        <article><small>Concluídas · Canceladas</small><strong>{{ roomDetail.summary.by_status.concluida }} · {{ roomDetail.summary.by_status.cancelada }}</strong></article>
        <article><small>Em andamento</small><strong>{{ roomDetail.summary.by_status.em_andamento }}</strong></article>
        <article><small>Recusadas</small><strong>{{ roomDetail.summary.by_status.recusada }}</strong></article>
      </div>
      <div class="section-title room-detail-filters">
        <label>De <input v-model="periodFrom" type="date" /></label>
        <label>Até <input v-model="periodTo" type="date" :min="periodFrom" /></label>
        <span>Os indicadores e a lista usam o período selecionado e os filtros aplicados.</span>
      </div>
      <div class="tabs room-tabs">
        <button :class="{ selected: roomTab === 'overview' }" @click="roomTab = 'overview'">Visão geral</button>
        <button :class="{ selected: roomTab === 'agenda' }" @click="roomTab = 'agenda'">Agenda e histórico</button>
        <button :class="{ selected: roomTab === 'people' }" @click="roomTab = 'people'">Pessoas e reservas</button>
      </div>
      <section v-if="roomTab === 'overview'" class="management-panel">
        <h3>Próxima reserva</h3>
        <p v-if="roomCards.find((room) => room.id === selectedRoomId)?.next_booking">
          {{ roomDateLabel(roomCards.find((room) => room.id === selectedRoomId).next_booking.date) }} ·
          {{ roomCards.find((room) => room.id === selectedRoomId).next_booking.start_time }}–{{ roomCards.find((room) => room.id === selectedRoomId).next_booking.end_time }}
        </p>
        <p v-else>Não há reservas pendentes ou confirmadas futuras cadastradas.</p>
        <h3>Horários disponíveis · {{ roomDateLabel(roomDetail.availability?.date || roomDate) }}</h3>
        <p v-if="!roomDetail.availability">A disponibilidade aparece após a configuração e ativação da sala.</p>
        <div v-else-if="roomDetail.availability.free_slots.length" class="room-slot-list">
          <span v-for="slot in roomDetail.availability.free_slots" :key="slot.start_time">{{ slot.start_time }}–{{ slot.end_time }}</span>
        </div>
        <p v-else>{{ roomDetail.availability.message || "Sem horários livres nesta data." }}</p>
        <label>Consultar disponibilidade em <input v-model="roomDate" type="date" /></label>
      </section>
      <section v-if="roomTab === 'agenda'" class="management-panel">
        <div class="section-title">
          <h3>Agenda e histórico</h3>
          <div class="tabs"><button v-for="mode in ['Mês', 'Semana', 'Dia']" :key="mode" :class="{ selected: roomView === mode }" @click="roomView = mode">{{ mode }}</button></div>
        </div>
        <div class="agenda-controls"><button class="secondary" @click="moveRoomPeriod(-1)" aria-label="Período anterior">←</button><strong>{{ roomDateLabel(roomRange.from) }} — {{ roomDateLabel(roomRange.to) }}</strong><button class="secondary" @click="moveRoomPeriod(1)" aria-label="Próximo período">→</button></div>
        <label>Data de referência <input v-model="roomDate" type="date" /></label>
        <div class="month-agenda" :class="{ 'single-day': roomView === 'Dia' }">
          <article v-for="n in roomPadding" :key="`room-blank-${n}`" aria-hidden="true"></article>
          <article v-for="date in roomCalendarDates" :key="date"><strong>{{ roomDateLabel(date) }}</strong>
            <div v-for="booking in roomDetail.bookings.data.filter((item) => item.date === date)" :key="booking.id" class="agenda-event" :class="{ 'is-pending': booking.status === 'pendente', 'is-cancelled': ['cancelada', 'recusada'].includes(booking.status) }">
              <strong>{{ booking.start_time }}–{{ booking.end_time }}</strong><span>{{ booking.status_label }}</span><small>{{ booking.requester?.name || "Solicitante indisponível" }}</small>
            </div>
          </article>
        </div>
        <p v-if="!roomDetail.bookings.data.length" class="feedback">Nenhuma reserva encontrada no período e filtros selecionados.</p>
        <div class="room-pagination"><button class="secondary" :disabled="roomDetail.bookings.meta.current_page <= 1" @click="roomPage--">Anterior</button><span>Página {{ roomDetail.bookings.meta.current_page }} de {{ roomDetail.bookings.meta.last_page }} · {{ roomDetail.bookings.meta.total }} reservas</span><button class="secondary" :disabled="roomDetail.bookings.meta.current_page >= roomDetail.bookings.meta.last_page" @click="roomPage++">Próxima</button></div>
      </section>
      <section v-if="roomTab === 'people'" class="management-panel">
        <div class="section-title"><h3>Pessoas e reservas</h3><span>{{ roomDetail.bookings.meta.total }} registros no período</span></div>
        <div class="room-people-filters"><label>Buscar solicitante <input v-model="roomSearch" type="search" placeholder="Nome da pessoa" /></label><label>Situação <select v-model="roomStatus"><option value="">Todas</option><option value="pendente">Pendente</option><option value="confirmada">Confirmada</option><option value="em_andamento">Em andamento</option><option value="concluida">Concluída</option><option value="recusada">Recusada</option><option value="cancelada">Cancelada</option></select></label></div>
        <div class="room-booking-list">
          <article v-for="booking in roomDetail.bookings.data" :key="booking.id" tabindex="0" role="button" :aria-label="`Abrir reserva de ${booking.requester?.name || 'solicitante'}`" @click="selectedBooking = booking" @keydown.enter="selectedBooking = booking">
            <div><strong>{{ booking.requester?.name || "Solicitante indisponível" }}</strong><small>{{ booking.requester?.phone || "Contato não cadastrado" }}</small></div>
            <div><strong>{{ roomDateLabel(booking.date) }}</strong><small>{{ booking.start_time }}–{{ booking.end_time }}</small></div>
            <div><strong>Profissional no atendimento</strong><small>{{ booking.professional?.name || "Não informado no cadastro" }}</small></div>
            <span class="space-status" :class="{ pending: booking.status === 'pendente', inactive: ['cancelada', 'recusada'].includes(booking.status) }">{{ booking.status_label }}</span>
          </article>
        </div>
        <p v-if="!roomDetail.bookings.data.length" class="feedback">Nenhuma reserva encontrada com esses filtros.</p>
        <div class="room-pagination"><button class="secondary" :disabled="roomDetail.bookings.meta.current_page <= 1" @click="roomPage--">Anterior</button><span>Página {{ roomDetail.bookings.meta.current_page }} de {{ roomDetail.bookings.meta.last_page }} · {{ roomDetail.bookings.meta.total }} reservas</span><button class="secondary" :disabled="roomDetail.bookings.meta.current_page >= roomDetail.bookings.meta.last_page" @click="roomPage++">Próxima</button></div>
      </section>
      <div v-if="selectedBooking" class="room-booking-overlay" role="presentation" @click.self="selectedBooking = null">
        <section class="room-booking-dialog" role="dialog" aria-modal="true" aria-label="Detalhes da reserva">
          <div class="section-title"><h3>Detalhes da reserva</h3><button class="icon" aria-label="Fechar detalhes" @click="selectedBooking = null">×</button></div>
          <p><strong>Solicitante:</strong> {{ selectedBooking.requester?.name || "Indisponível" }}</p>
          <p><strong>Contato:</strong> {{ selectedBooking.requester?.phone || "Não cadastrado" }}</p>
          <p><strong>Profissional no atendimento:</strong> {{ selectedBooking.professional?.name || "Não informado no cadastro" }}</p>
          <p><strong>Data:</strong> {{ roomDateLabel(selectedBooking.date) }}</p>
          <p><strong>Horário:</strong> {{ selectedBooking.start_time }}–{{ selectedBooking.end_time }}</p>
          <p><strong>Participantes informados:</strong> {{ selectedBooking.attendees ?? "Não informado" }}</p>
          <p><strong>Situação:</strong> {{ selectedBooking.status_label }}</p>
        </section>
      </div>
    </template>
  </section>
  <section v-else class="web-dashboard" aria-label="Dashboard de reservas">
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
    <section class="management-panel room-dashboard-section">
      <div class="section-title room-card-section-title">
        <div><h2>Salas Cresendo</h2><p>Indicadores calculados pela API para o período escolhido.</p></div>
        <div class="room-period-filters"><label>De <input v-model="periodFrom" type="date" /></label><label>Até <input v-model="periodTo" type="date" :min="periodFrom" /></label></div>
      </div>
      <p v-if="roomCardsError" class="error" role="alert">{{ roomCardsError }}</p>
      <p v-else-if="!roomCards.length" class="feedback">Nenhuma sala disponível para este perfil.</p>
      <div v-else class="room-dashboard-cards">
        <article v-for="room in roomCards" :key="room.id" class="room-dashboard-card" :style="{ '--room-accent': roomAccent(room) }" :tabindex="canRoomDetails ? 0 : -1" :role="canRoomDetails ? 'button' : 'article'" :aria-label="`Abrir detalhes de ${room.name}`" :aria-disabled="!canRoomDetails" @click="canRoomDetails && openRoom(room.id)" @keydown.enter="canRoomDetails && openRoom(room.id)" @keydown.space.prevent="canRoomDetails && openRoom(room.id)">
          <img :src="roomImage(room)" :alt="`Ilustração de ${room.name}`" />
          <div class="room-dashboard-card-content">
            <div class="section-title"><h3>{{ room.name }}</h3><span class="space-status" :class="{ pending: room.status === 'configuracao_pendente', inactive: room.status === 'inativa' }">{{ roomStatusLabel(room.status) }}</span></div>
            <div class="room-card-numbers"><span><strong>{{ room.reservation_count }}</strong> reservas</span><span><strong>{{ room.distinct_people }}</strong> pessoas distintas</span><span><strong>{{ room.capacity ?? "—" }}</strong> capacidade</span></div>
            <p class="room-card-next">Próxima reserva: <strong v-if="room.next_booking">{{ roomDateLabel(room.next_booking.date) }} · {{ room.next_booking.start_time }}</strong><span v-else>nenhuma futura</span></p>
            <div class="room-occupancy-label"><span>Ocupação atual</span><strong>{{ room.occupancy.people }} / {{ room.capacity ?? "—" }} · {{ room.occupancy.rate }}%</strong></div>
            <div class="room-occupancy-track" role="img" :aria-label="`Ocupação de ${room.name}: ${room.occupancy.rate}%`"><span :style="{ width: `${room.occupancy.rate}%` }"></span></div>
            <small class="room-card-status">{{ room.by_status.pendente }} pendentes · {{ room.by_status.confirmada }} confirmadas · {{ room.by_status.em_andamento }} concluídas · {{ room.by_status.cancelada }} canceladas · {{ room.by_status.recusada }} recusadas</small>
          </div>
        </article>
      </div>
    </section>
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
    <section v-if="canBookingCalendar" class="management-panel">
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
