<script setup>
import Dashboard from "./Dashboard.vue";
import { ref, reactive, computed, watch, nextTick, onMounted } from "vue";
import {
  Sprout,
  House,
  Building2,
  CalendarDays,
  ArrowUpRight,
  Search,
  ChevronLeft,
  ChevronRight,
  LogOut,
  Users,
  ShieldCheck,
  Clock3,
  Check,
  Monitor,
  Heart,
  ArrowRight,
  Eye,
  EyeOff,
  Sun,
  Moon,
  SlidersHorizontal,
  X,
  MapPin,
  Plus,
  Save,
  LoaderCircle,
  
} from "lucide-vue-next";
import { initialUsers } from "./data";
import * as api from "./api";
import { toSpace, toRecord, toNotification, PROFILE_LABEL } from "./adapters";
import Admin from "./Admin.vue";
import History from "./History.vue";

const previewSpace =
  import.meta.env.DEV &&
  new URLSearchParams(window.location.search).get("preview") === "create-space";
const page = ref(previewSpace ? "create-space" : "login");
const sidebarOpen = ref(false);
const profile = ref(previewSpace ? "Gestor" : "Voluntário");
const name = ref("");
const email = ref("");
const password = ref("");
const error = ref("");
const showPassword = ref(false);
const light = ref(false);
const query = ref("");
const category = ref("Todos");
const capacity = ref(0);
const equipment = ref("Todos");
const onlyFavorites = ref(false);
const selected = ref(null);
const selectedSlot = ref(null);
const date = ref(new Date().toLocaleDateString("en-CA"));
const activity = ref("");
const bookingMessage = ref("");
const statusFilter = ref("Todos");
const adminMessage = ref("");
const favorites = ref(loadData("sesfa-favorites", []));
// Dados que agora vêm da API (o protótipo guardava tudo no localStorage)
const spaces = reactive([]);
const records = ref([]);
const pendingProfiles = ref([]);
const userId = ref(null);
const loadError = ref("");
const WEEKDAYS = [
  { value: 1, label: "Seg" },
  { value: 2, label: "Ter" },
  { value: 3, label: "Qua" },
  { value: 4, label: "Qui" },
  { value: 5, label: "Sex" },
  { value: 6, label: "Sáb" },
  { value: 7, label: "Dom" },
];

function emptySpaceForm() {
  return {
    name: "", category: "sala_de_aula", description: "", capacity: "",
    responsibleId: "", block: "", floor: "", identification: "",
    amenities: [], days: [1, 2, 3, 4, 5], opensAt: "08:00", closesAt: "20:00",
    minAdvanceDays: 1, maxDurationHours: 2, requiresApproval: true,
  };
}

const spaceForm = reactive(emptySpaceForm());
const responsibleOptions = ref([]);
const amenityOptions = ref([]);
const spaceFormErrors = ref({});
const spaceFormMessage = ref("");
const savingSpace = ref(false);
const equipmentOptions = computed(() => [...new Set(spaces.flatMap((space) => space.equipment))].sort());

function handleSidebarLogo() {
  page.value = "home";
}

function showSidebar() {
  if (!window.matchMedia("(max-width: 800px)").matches) sidebarOpen.value = true;
}

function hideSidebar() {
  if (!window.matchMedia("(max-width: 800px)").matches) sidebarOpen.value = false;
}
const availabilityData = ref(null);
const users = ref(loadUsers());
const rules = ref(
  loadData("sesfa-rules", { advance: 1, maximum: 2, approval: true }),
);

function loadData(key, initialValue) {
  const saved = localStorage.getItem(key);
  if (!saved) return initialValue;
  try {
    return JSON.parse(saved);
  } catch {
    return initialValue;
  }
}

function loadUsers() {
  const savedUsers = loadData("sesfa-users", initialUsers);
  if (!Array.isArray(savedUsers)) return initialUsers;

  const defaultUsers = initialUsers.map((defaultUser) => {
    const savedUser = savedUsers.find((user) => user.id === defaultUser.id);
    return {
      ...defaultUser,
      ...savedUser,
      email: defaultUser.email,
      password: defaultUser.password,
    };
  });
  const additionalUsers = savedUsers.filter(
    (user) => !initialUsers.some((defaultUser) => defaultUser.id === user.id),
  );
  return [...defaultUsers, ...additionalUsers];
}

const visibleSpaces = computed(() => {
  if (profile.value === "Responsável pelo Espaço") {
    return spaces.filter((space) => space.responsibleId === userId.value);
  }
  return spaces;
});

const filtered = computed(() => {
  return visibleSpaces.value.filter((space) => {
    if (category.value !== "Todos" && space.category !== category.value)
      return false;
    if (!space.name.toLowerCase().includes(query.value.toLowerCase()))
      return false;
    if (space.capacity < capacity.value) return false;
    if (
      equipment.value !== "Todos" &&
      !space.equipment.includes(equipment.value)
    )
      return false;
    if (onlyFavorites.value && !favorites.value.includes(space.id))
      return false;
    return true;
  });
});

const current = computed(() => {
  const space = visibleSpaces.value.find(
    (space) => space.id === selected.value,
  );
  return space || visibleSpaces.value[0];
});

const formattedDate = computed(() => {
  const day = new Date((date.value || "2026-11-10") + "T12:00:00");
  return day.toLocaleDateString("pt-BR", {
    weekday: "long",
    day: "numeric",
    month: "long",
    year: "numeric",
  });
});

const week = computed(() => {
  const monday = new Date((date.value || "2026-11-10") + "T12:00:00");
  const weekday = monday.getDay();
  const daysSinceMonday = weekday === 0 ? 6 : weekday - 1;
  monday.setDate(monday.getDate() - daysSinceMonday);
  const days = [];
  for (let i = 0; i < 7; i++) {
    const day = new Date(monday);
    day.setDate(monday.getDate() + i);
    days.push({
      iso: day.toISOString().slice(0, 10),
      label: day.toLocaleDateString("pt-BR", { weekday: "short" }),
      day: day.getDate(),
    });
  }
  return days;
});

// A API já devolve só o que cada perfil pode ver
const scopedRecords = computed(() => records.value);

const shownRecords = computed(() => {
  if (profile.value === "Voluntário")
    return scopedRecords.value.filter((reservation) => {
      const active =
        ["Pendente", "Confirmada"].includes(reservation.status) &&
        reservation.date >= new Date().toLocaleDateString("en-CA");
      return reservationTab.value === "Ativas" ? active : !active;
    });
  if (statusFilter.value === "Todos") return scopedRecords.value;
  return scopedRecords.value.filter(
    (reservation) => reservation.status === statusFilter.value,
  );
});

const pending = computed(() => {
  return scopedRecords.value.filter(
    (reservation) => reservation.status === "Pendente",
  );
});

const confirmed = computed(() => {
  return records.value.filter(
    (reservation) => reservation.status === "Confirmada",
  ).length;
});

const confirmedForProfile = computed(() => {
  return scopedRecords.value.filter(
    (reservation) => reservation.status === "Confirmada",
  ).length;
});

const cancellationRate = computed(() => {
  if (records.value.length === 0) return 0;
  const cancelled = records.value.filter(
    (reservation) => reservation.status === "Cancelada",
  );
  return Math.round((cancelled.length / records.value.length) * 100);
});

const usage = computed(() => {
  return spaces.map((space) => {
    const total = records.value.filter((reservation) => {
      return (
        reservation.space === space.id && reservation.status === "Confirmada"
      );
    }).length;
    return { id: space.id, name: space.name, total };
  });
});

// Blocos de 2h (08h–20h) livres, a partir da disponibilidade devolvida pela API
const slots = computed(() => {
  const free = (availabilityData.value?.free_slots ?? []).map((f) => [
    toMinutes(f.start_time),
    toMinutes(f.end_time),
  ]);
  const hours = [];
  for (let i = 0; i < 6; i++) {
    const start = (8 + i * 2) * 60;
    const busy = !free.some(([a, b]) => a <= start && b >= start + 120);
    hours.push({ time: timeLabel(i), busy });
  }
  return hours;
});

function timeLabel(index) {
  const start = String(8 + index * 2).padStart(2, "0");
  const end = String(10 + index * 2).padStart(2, "0");
  return start + ":00 — " + end + ":00";
}

function spaceName(id) {
  return spaces.find((space) => space.id === id)?.name ?? "Espaço";
}

function toMinutes(time) {
  const [h, m] = String(time).split(":").map(Number);
  return h * 60 + (m || 0);
}

function reservationTime(reservation) {
  if (reservation.startTime) {
    return reservation.startTime + " — " + reservation.endTime;
  }
  return (
    timeLabel(reservation.slot).split(" — ")[0] +
    " — " +
    timeLabel(reservation.endSlot - 1).split(" — ")[1]
  );
}

function shortDate(value) {
  return value.split("-").reverse().join("/");
}

function percentage(total) {
  if (confirmed.value === 0) return "0%";
  return (total / confirmed.value) * 100 + "%";
}

function countByTime(index) {
  return records.value.filter((reservation) => {
    return reservation.slot === index && reservation.status === "Confirmada";
  }).length;
}

async function login() {
  error.value = "";
  const typed = email.value.trim();
  if (!typed || !password.value) {
    error.value = "Informe seu e-mail e a senha.";
    return;
  }
  try {
    const data = await api.login(typed, password.value);
    if (data.requires_profile_selection) {
      // Mais de um perfil: o usuário escolhe como quer entrar
      pendingProfiles.value = data.profiles;
      password.value = "";
      return;
    }
    await enterApp(data.user, data.active_profile.slug);
  } catch (e) {
    error.value = api.errorMessage(e);
  }
}

async function chooseProfile(slug) {
  error.value = "";
  try {
    const data = await api.selectProfile(slug);
    pendingProfiles.value = [];
    await enterApp(data.user, data.active_profile.slug);
  } catch (e) {
    error.value = api.errorMessage(e);
  }
}

async function enterApp(user, slug) {
  name.value = user.name;
  userId.value = user.id;
  profile.value = PROFILE_LABEL[slug];
  password.value = "";
  onlyFavorites.value = false;
  query.value = "";
  category.value = "Todos";
  capacity.value = 0;
  equipment.value = "Todos";
  statusFilter.value = "Todos";
  await loadAll();
  page.value = "home";
}

async function logout() {
  await api.logout();
  records.value = [];
  notifications.value = [];
  spaces.splice(0, spaces.length);
  pendingProfiles.value = [];
  availabilityData.value = null;
  userId.value = null;
  loadError.value = "";
  email.value = "";
  password.value = "";
  page.value = "login";
}

async function loadSpaces() {
  const response = await api.spaces({ per_page: 100 });
  spaces.splice(0, spaces.length, ...response.data.map(toSpace));
}

async function openSpaceForm() {
  if (profile.value !== "Gestor") return;
  Object.assign(spaceForm, emptySpaceForm());
  spaceFormErrors.value = {};
  spaceFormMessage.value = "";
  page.value = "create-space";
  await loadSpaceFormOptions();
}

// Responsáveis ativos e equipamentos (com id) para os seletores do formulário
async function loadSpaceFormOptions() {
  if (previewSpace) return;
  try {
    const [people, items] = await Promise.all([
      api.users({ profile: "responsavel", status: "ativos", per_page: 100 }),
      api.amenities(),
    ]);
    responsibleOptions.value = people.data;
    amenityOptions.value = items.data;
  } catch (e) {
    spaceFormMessage.value = api.errorMessage(e);
  }
}

function cancelSpaceForm() {
  spaceFormMessage.value = "";
  page.value = previewSpace ? "login" : "spaces";
}

async function submitSpace() {
  if (profile.value !== "Gestor" || savingSpace.value) return;
  const errors = {};
  if (!spaceForm.name.trim()) errors.name = "Informe o nome do espaço.";
  if (!Number.isInteger(Number(spaceForm.capacity)) || Number(spaceForm.capacity) < 1) errors.capacity = "Informe uma capacidade válida.";
  if (!spaceForm.responsibleId) errors.responsibleId = "Escolha o responsável pelo espaço.";
  if (!spaceForm.block.trim() || !spaceForm.floor.trim() || !spaceForm.identification.trim()) errors.location = "Preencha bloco, andar e identificação.";
  if (!spaceForm.opensAt || !spaceForm.closesAt || spaceForm.closesAt <= spaceForm.opensAt) errors.hours = "O fechamento deve ser posterior à abertura.";
  if (!spaceForm.days.length) errors.days = "Marque ao menos um dia de funcionamento.";
  if (!Number.isInteger(Number(spaceForm.minAdvanceDays)) || Number(spaceForm.minAdvanceDays) < 0) errors.minAdvanceDays = "Informe uma antecedência válida.";
  if (!Number.isInteger(Number(spaceForm.maxDurationHours)) || Number(spaceForm.maxDurationHours) < 1) errors.maxDurationHours = "Informe uma duração válida.";
  spaceFormErrors.value = errors;
  spaceFormMessage.value = "";
  if (Object.keys(errors).length) return;

  if (previewSpace) {
    spaceFormMessage.value = "Prévia: validação concluída. Nenhum dado foi enviado.";
    return;
  }

  savingSpace.value = true;
  try {
    // `location` é um único texto no catálogo (ex.: "Bloco A · Térreo · Sala 101")
    await api.createSpace({
      name: spaceForm.name.trim(),
      category: spaceForm.category,
      description: spaceForm.description.trim() || null,
      capacity: Number(spaceForm.capacity),
      location: [spaceForm.block.trim(), spaceForm.floor.trim(), spaceForm.identification.trim()].join(" · "),
      responsible_id: Number(spaceForm.responsibleId),
      amenities: spaceForm.amenities, // ids dos equipamentos
      available_days: [...spaceForm.days].sort((a, b) => a - b), // 1 = segunda ... 7 = domingo
      opens_at: spaceForm.opensAt,
      closes_at: spaceForm.closesAt,
      min_advance_days: Number(spaceForm.minAdvanceDays),
      max_duration_hours: Number(spaceForm.maxDurationHours),
      requires_approval: spaceForm.requiresApproval,
    });
    await loadSpaces();
    page.value = "spaces";
    onlyFavorites.value = false;
    query.value = "";
    category.value = "Todos";
    showResult("Espaço cadastrado com sucesso.", false);
  } catch (e) {
    // A API devolve erros como "available_days.0": o prefixo diz qual campo é
    const localField = {
      opens_at: "hours", closes_at: "hours", available_days: "days",
      responsible_id: "responsibleId", min_advance_days: "minAdvanceDays",
      max_duration_hours: "maxDurationHours", requires_approval: "requiresApproval",
    };
    spaceFormErrors.value = Object.fromEntries(
      Object.entries(e.errors ?? {}).map(([key, value]) => {
        const field = key.split(".")[0];
        return [localField[field] ?? field, Array.isArray(value) ? value[0] : value];
      }),
    );
    spaceFormMessage.value = api.errorMessage(e);
  } finally {
    savingSpace.value = false;
  }
}

async function loadRecords() {
  const response =
    profile.value === "Voluntário"
      ? await api.myBookings({ per_page: 100 })
      : await api.recentBookings({ per_page: 200 });
  records.value = response.data.map((b) => toRecord(b, name.value));
}

async function loadAll() {
  loadError.value = "";
  try {
    await loadSpaces(); // espaços primeiro: as listas de reservas dependem deles
    await loadRecords();
    await loadNotifications();
  } catch (e) {
    loadError.value = api.errorMessage(e);
  }
}

async function loadAvailability() {
  availabilityData.value = null;
  if (!current.value || !date.value) return;
  try {
    const response = await api.availability(current.value.id, date.value);
    availabilityData.value = response.data;
  } catch {
    availabilityData.value = null;
  }
}

function favorite(id) {
  if (favorites.value.includes(id)) {
    favorites.value = favorites.value.filter((favoriteId) => favoriteId !== id);
  } else {
    favorites.value.push(id);
  }
  localStorage.setItem("sesfa-favorites", JSON.stringify(favorites.value));
}

function availability(space) {
  selected.value = space.id;
  selectedSlot.value = null;
  bookingMessage.value = "";
  page.value = "details";
}

async function changeStatus(reservation, status) {
  try {
    if (status === "Cancelada") {
      await api.cancelBooking(reservation.id);
    } else if (status === "Confirmada") {
      await api.approveBooking(reservation.id);
      showResult("Solicitação aprovada. O solicitante foi avisado.", false);
    } else if (status === "Recusada") {
      await api.rejectBooking(reservation.id);
      showResult("Solicitação recusada. O solicitante foi avisado.", false);
    }
    await loadRecords();
  } catch (e) {
    showResult(api.errorMessage(e), true);
    await loadRecords().catch(() => {}); // alguém pode ter analisado antes: atualiza a lista
  }
}

function shift(days) {
  const day = new Date(date.value + "T12:00:00");
  day.setDate(day.getDate() + days);
  date.value = day.toISOString().slice(0, 10);
  changeDate();
}

function saveRecords() {
  localStorage.setItem("sesfa-reservations", JSON.stringify(records.value));
}

async function requestBooking() {
  bookingMessage.value = "";
  if (selectedSlot.value === null || !activity.value.trim()) return;
  if (endSlot.value <= selectedSlot.value) {
    bookingMessage.value = "O horário de término deve ser depois do início.";
    showResult(bookingMessage.value, true);
    return;
  }

  if (!Number.isInteger(Number(attendees.value)) || Number(attendees.value) < 1) {
    bookingMessage.value = "Informe quantas pessoas vão usar o espaço.";
    showResult(bookingMessage.value, true);
    return;
  }

  const hour = (slot) => String(8 + slot * 2).padStart(2, "0") + ":00";
  
  try {
    const response = await api.createBooking({
      space_id: current.value.id,
      date: date.value,
      start_time: hour(selectedSlot.value),
      end_time: hour(endSlot.value),
      activity: activity.value.trim(),
      attendees: Number(attendees.value),
      notes: notes.value.trim() || null,
    });
    selectedSlot.value = null;
    activity.value = "";
    attendees.value = null;
    notes.value = "";
    bookingMessage.value =
      response.data.status === "pendente"
        ? "Solicitação enviada. Acompanhe o status em suas reservas."
        : "Reserva confirmada. Consulte os detalhes em suas reservas.";
    showResult(bookingMessage.value, false);
    await Promise.all([loadRecords(), loadAvailability(), loadNotifications()]);
  } catch (e) {
    bookingMessage.value = api.errorMessage(e);
    showResult(bookingMessage.value, true);
    if (e.status === 409) await loadAvailability(); // alguém reservou antes: atualiza os horários
  }
}

function saveAdmin() {
  if (profile.value !== "Gestor") return;
  const validAdvance =
    Number.isInteger(rules.value.advance) &&
    rules.value.advance >= 0 &&
    rules.value.advance <= 365;
  const validMaximum =
    Number.isInteger(rules.value.maximum) &&
    rules.value.maximum >= 2 &&
    rules.value.maximum <= 12;
  if (!validAdvance || !validMaximum) {
    adminMessage.value = "Revise os limites das regras de utilização.";
    return;
  }
  localStorage.setItem("sesfa-users", JSON.stringify(users.value));
  localStorage.setItem("sesfa-rules", JSON.stringify(rules.value));
  saveRecords();
  adminMessage.value = "Configurações salvas.";
}

async function exportReport() {
  try {
    await api.downloadReport("reservas", {}); // padrão: mês atual
  } catch (e) {
    showResult(api.errorMessage(e), true);
  }
}

const notes = ref("");
const attendees = ref(null);
const endSlot = ref(1);
const reservationTab = ref("Ativas");
const resultMessage = ref("");
const resultError = ref(false);
const dialog = ref(null);
let lastFocus = null;
const notifications = ref([]); // vem do servidor (GET /api/notificacoes)
const myNotifications = computed(() => notifications.value);
const reminders = computed(() =>
  records.value
    .filter(
      (r) =>
        r.owner === name.value &&
        r.status === "Confirmada" &&
        r.date >= new Date().toLocaleDateString("en-CA"),
    )
    .map((r) => ({
      id: "reminder-" + r.id,
      title: "Lembrete de reserva",
      text:
        spaceName(r.space) +
        " · " +
        shortDate(r.date) +
        " · " +
        timeLabel(r.slot),
    })),
);
watch(selectedSlot, (value) => {
  if (value !== null) endSlot.value = value + 1;
});

watch(page, (value) => {
  if (!userId.value) return;
  if (value === "notifications") loadNotifications();
  // Voltou para o início ou para as solicitações: traz as reservas mais recentes
  if (["home", "reservations"].includes(value)) loadRecords().catch(() => {});
});

function notify(title, text, owner = name.value) {
  notifications.value.unshift({
    id: Date.now(),
    owner,
    title,
    text,
    read: false,
  });
  localStorage.setItem(
    "sesfa-notifications",
    JSON.stringify(notifications.value),
  );
}
async function loadNotifications() {
  try {
    const response = await api.notifications({ per_page: 50 });
    notifications.value = response.data.map(toNotification);
  } catch {
    /* mantém a lista que já estava na tela */
  }
}

async function readNotifications() {
  try {
    await api.markAllNotificationsRead();
    notifications.value.forEach((n) => (n.read = true));
  } catch (e) {
    showResult(api.errorMessage(e), true);
  }
}

async function showResult(message, isError) {
  resultMessage.value = message;
  resultError.value = isError;
  lastFocus = document.activeElement;
  await nextTick();
  dialog.value.showModal();
}
function closeResult() {
  dialog.value.close();
  if (lastFocus?.isConnected) lastFocus.focus();
}

// Horários livres: busca na API quando abre a agenda/reserva ou troca espaço/data
watch([() => current.value?.id, date, page], () => {
  if (["booking", "calendar"].includes(page.value)) loadAvailability();
});

// Abriu a tela de notificações: busca os avisos mais recentes
watch(page, (value) => {
  if (value === "notifications") loadNotifications();
});

// Avisos novos (ex.: nova solicitação para o responsável) chegam sem precisar sair e entrar
setInterval(() => {
  if (!userId.value) return;
  loadNotifications();
  loadRecords().catch(() => {});
}, 30000);

// Recarregou a página com o token ainda válido: volta direto para dentro do sistema
onMounted(async () => {
  if (previewSpace) return;
  if (!api.getToken()) return;
  try {
    const data = await api.me();
    if (!data.active_profile) {
      api.setToken(null);
      return;
    }
    await enterApp(data.user, data.active_profile.slug);
  } catch {
    api.setToken(null);
  }
});

</script>
<template>
  <div class="app" :class="{ light, 'sidebar-open': sidebarOpen }">
    <a class="skip-link" href="#main-content">Pular para o conteúdo</a>
    <dialog
      ref="dialog"
      aria-labelledby="result-title"
      @cancel.prevent="closeResult"
    >
      <h2 id="result-title">
        {{
          resultError ? "Não foi possível concluir" : "Solicitação registrada"
        }}
      </h2>
      <p role="status">{{ resultMessage }}</p>
      <button class="primary" @click="closeResult">Entendi</button>
    </dialog>
    <template v-if="page === 'login'">
      <div class="auth-top">
        <a class="brand" href="#" @click.prevent="page = 'login'"
          ><Sprout /><span>AGENDIX</span></a
        ><span>AGENDAMENTO DE ESPAÇOS <i> / </i> AGENDIX</span
        ><button
          class="icon"
          @click="light = !light"
          aria-label="Alternar tema"
        >
          <Sun v-if="!light" /><Moon v-else />
        </button>
      </div>
      <main class="auth-layout">
        <section class="auth-story">
          <div class="story-image"></div>
          <div class="story-content">
            <span class="eyebrow">ESPAÇOS QUE CONECTAM PESSOAS</span>
            <h1>
              Grandes encontros<br />começam com um<br /><em
                >espaço disponível.</em
              >
            </h1>
            <p>
              Mais organização. Mais possibilidades.<br />Mais tempo para
              transformar vidas.
            </p>
            <div class="story-footer">
              <span><Sprout /> Juntos, fazemos acontecer.</span
              ><span>01 — 06</span>
            </div>
          </div>
        </section>
        <section class="auth-form">
          <form @submit.prevent="login">
            <span class="step">BOM TER VOCÊ AQUI</span>
            <h2>Acesse sua conta.</h2>
            <p>Entre para encontrar o espaço do seu próximo encontro.</p>
            <label for="email">Email</label
            ><input
              id="email"
              v-model="email"
              type="email"
              autocomplete="username"
              placeholder="seu email"
              required
            /><label for="password">Senha</label>
            <div class="password">
              <input
                id="password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="current-password"
                placeholder="No mínimo 6 caracteres"
                required
              /><button
                type="button"
                class="icon"
                @click="showPassword = !showPassword"
                :aria-label="showPassword ? 'Ocultar senha' : 'Mostrar senha'"
              >
                <EyeOff v-if="showPassword" /><Eye v-else />
              </button>
            </div>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
                        <div
              v-if="pendingProfiles.length"
              role="group"
              aria-label="Escolha como quer entrar"
            >
              <p class="help">Entrar como:</p>
              <button
                v-for="p in pendingProfiles"
                :key="p.slug"
                type="button"
                class="secondary wide"
                @click="chooseProfile(p.slug)"
              >
                {{ p.name }}
              </button>
            </div>
            <button class="primary wide">Entrar <ArrowRight /></button>
          </form>
        </section>
      </main>
      <footer class="auth-bottom">
        AGENDIX
        <span>Organizar para acolher melhor.</span>
      </footer>
    </template>
    <template v-else>
      <button
        v-if="!sidebarOpen"
        class="sidebar-hover-trigger"
        type="button"
        aria-label="Mostrar menu de navegação"
        aria-controls="primary-sidebar"
        @mouseenter="showSidebar"
        @focus="showSidebar"
      ></button>
      <aside id="primary-sidebar" class="sidebar" @mouseenter="showSidebar" @mouseleave="hideSidebar" @keydown.esc="hideSidebar">
        <span class="nav-label">PRINCIPAL</span>
        <nav aria-label="Navegação principal">
          <button
            @click="page = 'notifications'"
            :class="{ active: page === 'notifications' }"
          >
            <Clock3 /> Notificações
            <span class="count">{{
              myNotifications.filter((n) => !n.read).length
            }}</span>
          </button>
          <button
            :class="{ active: page === 'home' }"
            @click="
              page = 'home';
              onlyFavorites = false;
            "
          >
            <House /> Início</button
          ><button
            :class="{ active: page === 'spaces' && !onlyFavorites }"
            @click="
              page = 'spaces';
              onlyFavorites = false;
            "
          >
            <Building2 /> Espaços
            <span class="count">{{
              visibleSpaces.length.toString().padStart(2, "0")
            }}</span></button
          ><button
            :class="{ active: page === 'calendar' }"
            @click="page = 'calendar'"
          >
            <CalendarDays /> Disponibilidade</button
          ><button
            v-if="profile === 'Voluntário'"
            :class="{ active: page === 'spaces' && onlyFavorites }"
            @click="
              page = 'spaces';
              onlyFavorites = true;
            "
          >
            <Heart /> Favoritos
            <span class="count">{{
              favorites.length.toString().padStart(2, "0")
            }}</span></button
          ><button
            :class="{ active: page === 'reservations' }"
            @click="page = 'reservations'"
          >
            <CalendarDays />
            {{
              profile === "Voluntário"
                ? "Minhas reservas"
                : profile === "Gestor"
                  ? "Reservas globais"
                  : "Solicitações"
            }}</button
          ><template v-if="profile === 'Gestor'"
            ><button
              :class="{ active: page === 'reports' }"
              @click="page = 'reports'"
            >
              <Monitor /> Relatórios e indicadores</button
            ><button
              :class="{ active: page === 'admin' }"
              @click="page = 'admin'"
            >
              <ShieldCheck /> Administração</button
            ><button
              :class="{ active: page === 'history' }"
              @click="page = 'history'"
            >
              <Clock3 /> Histórico
            </button></template
          >
        </nav>
          <button
            class="logout"
            @click="logout"
          >
            <LogOut /> Sair
         </button>
      </aside>
      <div class="workspace">
        <header class="topbar">
          <a class="brand topbar-brand" href="#" aria-label="AGENDIX — ir para Início" @click.prevent="handleSidebarLogo"><Sprout /><span>AGENDIX</span></a>
          <div class="top-actions">
            <button
              class="icon"
              @click="light = !light"
              aria-label="Alternar tema"
            >
              <Sun v-if="!light" /><Moon v-else />
            </button>
            <div class="user-avatar">{{ name.slice(0, 1).toUpperCase() }}</div>
            <div class="user">
              <strong>{{ name }}</strong><small>{{ profile }}</small>
            </div>
          </div>
        </header>
        <main id="main-content" class="content">
          <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
          <Dashboard
            v-if="page === 'home' && profile !== 'Voluntário'"
            :spaces="visibleSpaces"
            :records="scopedRecords"
            :profile="profile"
          /><template v-if="page === 'home' && profile === 'Voluntário'">
            <div class="page-heading">
              <div>
                <span class="eyebrow">BEM-VINDO AO SEU ESPAÇO</span>
                <h1>Olá, {{ name }}<span class="green">.</span></h1>
                <p>Encontre o lugar ideal para fazer a diferença.</p>
              </div>
              <div class="today">
                <CalendarDays size="18" />
                {{
                  new Date().toLocaleDateString("pt-BR", {
                    day: "numeric",
                    month: "long",
                    year: "numeric",
                  })
                }}
              </div>
            </div>
            <section class="hero">
              <div>
                <span class="eyebrow"
                  >CONECTAR · COMPARTILHAR · TRANSFORMAR</span
                >
                <h2>Suas ideias merecem<br />o espaço certo.</h2>
                <p>
                  Conheça nossos ambientes e planeje<br />sua próxima atividade
                  na AGENDIX.
                </p>
                <button
                  class="primary"
                  @click="
                    page = 'spaces';
                    onlyFavorites = false;
                  "
                >
                  Explorar espaços <ArrowUpRight size="18" />
                </button>
              </div>
              <div class="hero-caption">
                <span class="dot"></span> AMBIENTES PARA NOVAS POSSIBILIDADES
              </div>
            </section>
            <div class="stats">
              <button
                @click="
                  page = 'spaces';
                  onlyFavorites = false;
                "
              >
                <span class="stat-icon"><Building2 /></span
                ><span
                  ><small>Espaços para descobrir</small
                  ><strong>05 <em>ambientes</em></strong></span
                ><ArrowUpRight /></button
              ><button @click="page = 'calendar'">
                <span class="stat-icon blue"><CalendarDays /></span
                ><span
                  ><small>Planeje sua atividade</small
                  ><strong>Agenda <em>de disponibilidade</em></strong></span
                ><ArrowUpRight /></button
              ><button
                @click="
                  page = 'spaces';
                  onlyFavorites = true;
                "
              >
                <span class="stat-icon"><Heart /></span
                ><span
                  ><small>Seus espaços favoritos</small
                  ><strong
                    >{{ favorites.length.toString().padStart(2, "0") }}
                    <em>salvos por você</em></strong
                  ></span
                ><ArrowUpRight />
              </button>
            </div>
            <div class="section-title">
              <div>
                <span class="eyebrow">ENCONTRE SEU PRÓXIMO DESTINO</span>
                <h2>Espaços em destaque</h2>
              </div>
              <button
                class="text-button"
                @click="
                  page = 'spaces';
                  onlyFavorites = false;
                "
              >
                Ver todos os espaços <ArrowRight size="17" />
              </button>
            </div>
            <div class="cards home-cards">
              <article
                v-for="s in spaces.slice(0, 3)"
                :key="s.id"
                class="space-card"
              >
                <div class="card-image">
                  <img :src="s.image" :alt="s.name" /><span
                    class="image-category"
                    >{{ s.category }}</span
                  ><button
                    class="favorite"
                    :class="{ saved: favorites.includes(s.id) }"
                    @click="favorite(s.id)"
                    :aria-label="`${favorites.includes(s.id) ? 'Remover' : 'Adicionar'} ${s.name} aos favoritos`"
                  >
                    <Heart size="18" />
                  </button>
                </div>
                <div class="card-body">
                  <div class="card-title">
                    <h3>{{ s.name }}</h3>
                    <ArrowUpRight size="20" />
                  </div>
                  <p>
                    <Users size="15" /> Até {{ s.capacity }} pessoas
                    <span>·</span> {{ s.floor }}
                  </p>
                  <div class="equipment">
                    <span v-for="e in s.equipment.slice(0, 2)" :key="e">{{
                      e
                    }}</span>
                  </div>
                  <button class="card-cta" @click="availability(s)">
                    Ver detalhes <ArrowRight size="16" />
                  </button>
                </div>
              </article>
            </div>
          </template>
          <template v-if="page === 'spaces'">
            <div class="page-heading">
              <div>
                <span class="eyebrow">LUGARES PARA FAZER ACONTECER</span>
                <h1>{{ onlyFavorites ? 'Seus favoritos' : profile === 'Responsável pelo Espaço' ? 'Meus espaços' : 'Nossos espaços' }}<span class="green">.</span></h1>
                <p>{{ onlyFavorites ? 'Seus ambientes preferidos, sempre por perto.' : 'Escolha o ambiente que combina com sua atividade.' }}</p>
              </div>
              <div class="space-heading-actions">
                <span class="result-count">{{ filtered.length }} espaços encontrados</span>
                <button v-if="profile === 'Gestor' && !onlyFavorites" class="primary" @click="openSpaceForm"><Plus size="17" /> Cadastrar espaço</button>
              </div>
            </div>
            <section class="filters">
              <div class="search"><Search size="19" /><input v-model="query" aria-label="Buscar espaço" placeholder="Buscar por nome do espaço..." /><button v-if="query" class="icon" @click="query = ''" aria-label="Limpar busca"><X size="16" /></button></div>
              <label><Users size="16" /><select v-model.number="capacity" aria-label="Capacidade mínima"><option :value="0">Todas as capacidades</option><option :value="25">25 pessoas ou mais</option><option :value="50">50 pessoas ou mais</option><option :value="100">100 pessoas ou mais</option></select></label>
              <label><SlidersHorizontal size="16" /><select v-model="equipment" aria-label="Equipamento"><option>Todos</option><option v-for="e in equipmentOptions" :key="e">{{ e }}</option></select></label>
            </section>
            <div class="tabs"><button v-for="c in ['Todos', 'Salas', 'Auditórios', 'Quadras', 'Laboratórios', 'Outros']" :key="c" :class="{ selected: category === c }" @click="category = c">{{ c }} <small>{{ c === 'Todos' ? spaces.length : spaces.filter(s => s.category === c).length }}</small></button></div>
            <div v-if="filtered.length" class="cards">
              <article v-for="s in filtered" :key="s.id" class="space-card">
                <div class="card-image"><img :src="s.image" :alt="s.name" /><span class="image-category">{{ s.category }}</span><button class="favorite" :class="{ saved: favorites.includes(s.id) }" @click="favorite(s.id)" :aria-label="`Alternar favorito ${s.name}`" :aria-pressed="favorites.includes(s.id)"><Heart size="18" /></button></div>
                <div class="card-body"><div class="card-title"><h3>{{ s.name }}</h3><span class="capacity"><Users size="14" /> {{ s.capacity }}</span></div><p><MapPin size="14" /> {{ s.floor }}</p><div class="equipment"><span v-for="e in s.equipment" :key="e">{{ e }}</span></div><button class="card-cta" @click="availability(s)">Ver detalhes <ArrowRight size="16" /></button></div>
              </article>
            </div>
            <div v-else class="empty"><Search /><h2>Nenhum espaço encontrado</h2><p>Tente outra busca ou ajuste os filtros.</p><button class="primary" @click="query = ''; category = 'Todos'; capacity = 0; equipment = 'Todos'; onlyFavorites = false">Limpar filtros</button></div>
          </template>
          <template v-if="page === 'create-space' && profile === 'Gestor'">
            <div class="page-heading">
              <div>
                <span class="eyebrow">GESTÃO DE AMBIENTES</span>
                <h1>Cadastrar espaço<span class="green">.</span></h1>
                <p>Informe os dados do ambiente para incluí-lo no catálogo.</p>
              </div>
            </div>
            <div v-if="previewSpace" class="preview-banner" role="status">
              <strong>Prévia de desenvolvimento</strong>
              <span>Este formulário é apenas visual. Os dados não são enviados nem salvos.</span>
            </div>
            <form class="space-form" @submit.prevent="submitSpace" novalidate>
              <section class="space-form-section">
                <div class="form-section-heading">
                  <span class="form-section-icon"><Building2 /></span>
                  <div><h2>Informações gerais</h2><p>Dados principais, capacidade e responsável pelo ambiente.</p></div>
                </div>
                <div class="form-grid">
                  <label class="form-field span-2">Nome do espaço <span class="required">*</span>
                    <input v-model="spaceForm.name" maxlength="120" placeholder="Ex.: Sala multiuso" :aria-invalid="!!spaceFormErrors.name" />
                    <small v-if="spaceFormErrors.name" class="field-error">{{ spaceFormErrors.name }}</small>
                  </label>
                  <label class="form-field">Categoria <span class="required">*</span>
                    <select v-model="spaceForm.category">
                      <option value="sala_de_aula">Sala de aula</option>
                      <option value="auditorio">Auditório</option>
                      <option value="laboratorio">Laboratório</option>
                      <option value="quadra">Quadra</option>
                      <option value="outros">Outros</option>
                    </select>
                  </label>
                  <label class="form-field">Capacidade máxima <span class="required">*</span>
                    <input v-model.number="spaceForm.capacity" type="number" min="1" step="1" placeholder="Ex.: 30" :aria-invalid="!!spaceFormErrors.capacity" />
                    <small v-if="spaceFormErrors.capacity" class="field-error">{{ spaceFormErrors.capacity }}</small>
                  </label>
                  <label class="form-field span-2">Responsável pelo espaço <span class="required">*</span>
                    <select v-model.number="spaceForm.responsibleId" :aria-invalid="!!spaceFormErrors.responsibleId">
                      <option value="">Selecione o responsável</option>
                      <option v-for="person in responsibleOptions" :key="person.id" :value="person.id">{{ person.name }} · {{ person.email }}</option>
                    </select>
                    <small v-if="spaceFormErrors.responsibleId" class="field-error">{{ spaceFormErrors.responsibleId }}</small>
                    <small v-else-if="!responsibleOptions.length && !previewSpace" class="field-error">Nenhum responsável ativo cadastrado. Cadastre um em Permissões e regras.</small>
                    <small v-else class="field-hint">É quem aprova ou recusa as solicitações de reserva deste espaço.</small>
                  </label>
                  <label class="form-field span-2">Descrição
                    <textarea v-model="spaceForm.description" rows="3" maxlength="1000" placeholder="Descreva o espaço e suas possibilidades de uso"></textarea>
                  </label>
                </div>
              </section>

              <section class="space-form-section">
                <div class="form-section-heading">
                  <span class="form-section-icon"><MapPin /></span>
                  <div><h2>Localização</h2><p>Bloco, andar e identificação serão reunidos no campo de localização do catálogo.</p></div>
                </div>
                <div class="form-grid">
                  <label class="form-field">Bloco <span class="required">*</span>
                    <input v-model="spaceForm.block" placeholder="Ex.: Bloco A" :aria-invalid="!!spaceFormErrors.location" />
                  </label>
                  <label class="form-field">Andar <span class="required">*</span>
                    <input v-model="spaceForm.floor" placeholder="Ex.: Térreo ou 1º andar" :aria-invalid="!!spaceFormErrors.location" />
                  </label>
                  <label class="form-field span-2">Localização ou identificação <span class="required">*</span>
                    <input v-model="spaceForm.identification" placeholder="Ex.: Sala 101, próximo à recepção" :aria-invalid="!!spaceFormErrors.location" />
                    <small v-if="spaceFormErrors.location" class="field-error">{{ spaceFormErrors.location }}</small>
                  </label>
                </div>
              </section>

              <section class="space-form-section">
                <div class="form-section-heading">
                  <span class="form-section-icon"><Monitor /></span>
                  <div><h2>Estrutura e equipamentos</h2><p>Marque o que o espaço oferece.</p></div>
                </div>
                <div v-if="amenityOptions.length" class="equipment-picker">
                  <label v-for="item in amenityOptions" :key="item.id" class="equipment-option">
                    <input v-model="spaceForm.amenities" type="checkbox" :value="item.id" />{{ item.name }}
                  </label>
                </div>
                <p v-else class="form-note">Nenhum equipamento cadastrado ainda.</p>
              </section>

              <section class="space-form-section">
                <div class="form-section-heading">
                  <span class="form-section-icon"><Clock3 /></span>
                  <div><h2>Configurações de utilização</h2><p>Defina o período de funcionamento e as regras das reservas.</p></div>
                </div>
                <div class="form-grid">
                  <label class="form-field">Horário de abertura <span class="required">*</span>
                    <input v-model="spaceForm.opensAt" type="time" :aria-invalid="!!spaceFormErrors.hours" />
                  </label>
                  <label class="form-field">Horário de fechamento <span class="required">*</span>
                    <input v-model="spaceForm.closesAt" type="time" :aria-invalid="!!spaceFormErrors.hours" />
                    <small v-if="spaceFormErrors.hours" class="field-error">{{ spaceFormErrors.hours }}</small>
                  </label>
                  <div class="form-field span-2">
                    <span>Dias de funcionamento <span class="required">*</span></span>
                    <div class="equipment-picker">
                      <label v-for="day in WEEKDAYS" :key="day.value" class="equipment-option">
                        <input v-model="spaceForm.days" type="checkbox" :value="day.value" />{{ day.label }}
                      </label>
                    </div>
                    <small v-if="spaceFormErrors.days" class="field-error">{{ spaceFormErrors.days }}</small>
                    <small v-else class="field-hint">Dias da semana em que o espaço pode ser reservado.</small>
                  </div>
                  <label class="form-field">Antecedência mínima (dias) <span class="required">*</span>
                    <input v-model.number="spaceForm.minAdvanceDays" type="number" min="0" step="1" :aria-invalid="!!spaceFormErrors.minAdvanceDays" />
                    <small v-if="spaceFormErrors.minAdvanceDays" class="field-error">{{ spaceFormErrors.minAdvanceDays }}</small>
                    <small v-else class="field-hint">Quantos dias antes a reserva precisa ser feita. Use 0 para permitir no mesmo dia.</small>
                  </label>
                  <label class="form-field">Duração máxima (horas) <span class="required">*</span>
                    <input v-model.number="spaceForm.maxDurationHours" type="number" min="1" step="1" :aria-invalid="!!spaceFormErrors.maxDurationHours" />
                    <small v-if="spaceFormErrors.maxDurationHours" class="field-error">{{ spaceFormErrors.maxDurationHours }}</small>
                    <small v-else class="field-hint">Tempo máximo de cada reserva.</small>
                  </label>
                  <fieldset class="form-field span-2 approval-field">
                    <legend>Exigir aprovação para reservas?</legend>
                    <label><input v-model="spaceForm.requiresApproval" type="radio" :value="true" /> Sim</label>
                    <label><input v-model="spaceForm.requiresApproval" type="radio" :value="false" /> Não</label>
                    <small class="field-hint">Com "Sim", o responsável precisa aprovar cada solicitação. Com "Não", a reserva já nasce confirmada.</small>
                  </fieldset>
                </div>
              </section>

              <p v-if="spaceFormMessage" :class="previewSpace ? 'feedback' : 'error'" :role="previewSpace ? 'status' : 'alert'">{{ spaceFormMessage }}</p>
              <div class="space-form-actions">
                <button type="button" class="secondary" :disabled="savingSpace" @click="cancelSpaceForm">{{ previewSpace ? 'Fechar prévia' : 'Cancelar' }}</button>
                <button type="submit" class="primary" :disabled="savingSpace">
                  <LoaderCircle v-if="savingSpace" class="spin" size="17" /><Save v-else size="17" />
                  {{ savingSpace ? 'Salvando...' : previewSpace ? 'Testar validação' : 'Salvar espaço' }}
                </button>
              </div>
            </form>
          </template>
          <template v-if="page === 'details'">
            <button class="text-button" @click="page = 'spaces'">
              ← Voltar aos espaços
            </button>
            <div class="detail-page">
              <img
                class="detail-photo"
                :src="current.image"
                :alt="'Foto de ' + current.name"
              /><span class="eyebrow">{{ current.category }}</span>
              <h1>{{ current.name }}</h1>
              <p>{{ current.floor }}</p>
              <h2>Capacidade e estrutura</h2>
              <p>Até {{ current.capacity }} pessoas</p>
              <div class="equipment">
                <span v-for="item in current.equipment" :key="item">{{
                  item
                }}</span>
              </div>
              <h2>Sobre o espaço</h2>
              <p>{{ current.description }}</p>
              <h2>Regras de uso</h2>
                <ul>
                  <li v-for="rule in current.rules" :key="rule">{{ rule }}</li>
                  <li>
                    Solicite com pelo menos {{ current.minAdvanceDays }} dia(s) de
                    antecedência.
                  </li>
                  <li>Tempo máximo de uso: {{ current.maxDurationHours }} horas.</li>
                  <li>Funcionamento: {{ current.opensAt }} às {{ current.closesAt }}.</li>
                </ul>
              <button
                class="primary"
                @click="
                  page = 'booking';
                  selectedSlot = null;
                  notes = '';
                  bookingMessage = '';
                "
              >
                Solicitar reserva</button
              ><button class="secondary" @click="page = 'calendar'">
                Ver disponibilidade
              </button>
            </div>
          </template>
          <template v-if="page === 'booking'">
            <button class="text-button" @click="page = 'details'">
              ← Detalhes do espaço
            </button>
            <h1>Solicitar reserva</h1>
            <div class="booking-summary">
              <img :src="current.image" :alt="current.name" />
              <div>
                <h2>{{ current.name }}</h2>
                <p>Até {{ current.capacity }} pessoas · {{ current.floor }}</p>
              </div>
            </div>
            <form class="reservation-form" @submit.prevent="requestBooking">
              <label
                >Data da reserva<input
                  type="date"
                  v-model="date"
                  required
                  @change="changeDate"
              /></label>
              <p
                v-if="availabilityData && !availabilityData.available"
                class="error"
                role="status"
              >
                {{ availabilityData.message }}
              </p>
              <label
                >Horário de início<select v-model="selectedSlot" required>
                  <option :value="null" disabled>Selecione um horário</option>
                  <option v-for="(slot, i) in slots" :key="i" :value="i">
                    {{ timeLabel(i).split(" — ")[0] }}
                    {{
                      slot.busy
                        ? availabilityData?.available === false
                          ? "· Indisponível"
                          : "· Ocupado"
                        : ""
                    }}
                  </option>
                </select></label
              ><label
                >Horário de término<select v-model="endSlot" required>
                  <option v-for="i in 6" :key="i" :value="i">
                    {{ String(8 + i * 2).padStart(2, "0") }}:00
                  </option>
                </select></label
              ><label
                >Finalidade / atividade<input
                  v-model="activity"
                  required
                  maxlength="120"
                  placeholder="Ex.: Reunião de estudos" /></label
              ><label
                >Quantidade de pessoas<input
                  type="number"
                  v-model.number="attendees"
                  required
                  min="1"
                  :max="current.capacity"
                  placeholder="Ex.: 25" /></label
              ><label
                >Observações (opcional)<textarea
                  v-model="notes"
                  maxlength="500"
                  rows="4"
                  placeholder="Informe necessidades para a atividade"
                ></textarea></label
              ><button class="primary">Enviar solicitação</button>
              <p v-if="bookingMessage" role="status">{{ bookingMessage }}</p>
            </form>
          </template>
          <template v-if="page === 'notifications'"
            ><div class="page-heading">
              <div>
                <span class="eyebrow">SUA AGENDA EM DIA</span>
                <h1>Notificações</h1>
                <p>Avisos e lembretes das suas reservas.</p>
              </div>
              <button class="secondary" @click="readNotifications">
                Marcar como lidas
              </button>
            </div>
            <section class="management-panel">
              <article
                v-for="n in myNotifications"
                :key="n.id"
                class="notification"
                :class="{ unread: !n.read }"
              >
                <Check />
                <div>
                  <h3>
                    {{ n.title }} <small v-if="!n.read">· Não lida</small>
                  </h3>
                  <p>{{ n.text }}</p>
                </div>
              </article>
              <article v-for="n in reminders" :key="n.id" class="notification">
                <Clock3 />
                <div>
                  <h3>{{ n.title }}</h3>
                  <p>{{ n.text }}</p>
                </div>
              </article>
              <div
                v-if="!myNotifications.length && !reminders.length"
                class="empty"
              >
                <h2>Tudo em dia</h2>
                <p>Seus avisos e lembretes aparecerão aqui.</p>
              </div>
            </section></template
          >
          <template v-if="page === 'calendar'">
            <div class="page-heading">
              <div>
                <span class="eyebrow">PLANEJE SEU PRÓXIMO ENCONTRO</span>
                <h1>Disponibilidade<span class="green">.</span></h1>
                <p>Uma visão clara dos horários de cada ambiente.</p>
              </div>
              <div class="date-picker">
                <label for="date">Consultar data</label
                ><input
                  id="date"
                  type="date"
                  v-model="date"
                  @change="changeDate"
                  required
                />
              </div>
            </div>
            <div v-if="current" class="calendar-layout">
              <aside class="space-detail">
                <img :src="current.image" :alt="current.name" />
                <div class="detail-body">
                  <span class="eyebrow">{{ current.category }}</span>
                  <h2>{{ current.name }}</h2>
                  <p><MapPin size="15" /> {{ current.floor }}</p>
                  <p>
                    <Users size="16" /> Capacidade:
                    {{ current.capacity }} pessoas
                  </p>
                  <div class="equipment">
                    <span v-for="e in current.equipment" :key="e">{{ e }}</span>
                  </div>
                  <hr />
                  <h4>Sobre o espaço</h4>
                  <p>{{ current.description }}</p>
                  <h4>Cuide deste lugar</h4>
                  <p>
                    Mantenha o ambiente limpo e respeite o horário de
                    utilização.
                  </p>
                </div>
              </aside>
              <section class="agenda">
                <div class="agenda-header">
                  <div>
                    <h2>Agenda de espaços</h2>
                    <p>Selecione um ambiente e consulte seus horários.</p>
                  </div>
                  <div class="legend">
                    <span><i class="free-dot"></i> Disponível</span
                    ><span><i class="busy-dot"></i> Ocupado</span>
                  </div>
                </div>
                <div class="space-tabs">
                  <button
                    v-for="s in visibleSpaces"
                    :key="s.id"
                    :class="{ selected: current.id === s.id }"
                    @click="
                      selected = s.id;
                      selectedSlot = null;
                    "
                  >
                    {{ s.name }}
                  </button>
                </div>
                <div class="week-heading">
                  <button
                    class="icon"
                    @click="shift(-7)"
                    aria-label="Semana anterior"
                  >
                    <ChevronLeft /></button
                  ><strong>{{ formattedDate }}</strong
                  ><button
                    class="icon"
                    @click="shift(7)"
                    aria-label="Próxima semana"
                  >
                    <ChevronRight />
                  </button>
                </div>
                <div class="week">
                  <button
                    v-for="d in week"
                    :key="d.iso"
                    :class="{ selected: date === d.iso }"
                    @click="
                      date = d.iso;
                      selectedSlot = null;
                    "
                  >
                    <small>{{ d.label }}</small><strong>{{ d.day }}</strong>
                  </button>
                </div>
                <div class="slot-label">
                  <span>HORÁRIO</span><span>DISPONIBILIDADE</span>
                </div>
                <button
                  v-for="(slot, i) in slots"
                  :key="i"
                  class="slot"
                  :disabled="slot.busy"
                  :class="{ occupied: slot.busy, picked: selectedSlot === i }"
                  @click="
                    selectedSlot = i;
                    endSlot = i + 1;
                  "
                >
                  <span><Clock3 size="17" /> {{ slot.time }}</span
                  ><span class="status"
                    ><component
                      :is="slot.busy ? ShieldCheck : Check"
                      size="14"
                    />
                    {{
                      slot.busy
                        ? "Ocupado"
                        : selectedSlot === i
                          ? "Selecionado"
                          : "Disponível"
                    }}</span
                  >
                </button>
                <div class="agenda-note" aria-live="polite">
                  <CalendarDays size="20" /><span v-if="selectedSlot !== null"
                    ><strong
                      >{{ slots[selectedSlot].time }} ·
                      {{ current.name }}</strong
                    ><br />Informe a atividade para solicitar este
                    horário.</span
                  ><span v-else
                    >Escolha um horário disponível para consultar.</span
                  >
                </div>
                <form
                  v-if="selectedSlot !== null"
                  class="booking-form"
                  @submit.prevent="requestBooking"
                >
                  <label for="activity">Atividade / finalidade</label
                  ><input
                    id="activity"
                    v-model="activity"
                    placeholder="Ex.: Reunião de estudos"
                    required
                    maxlength="120"
                  /><label for="attendees">Quantidade de pessoas</label
                ><input
                  id="attendees"
                  type="number"
                  v-model.number="attendees"
                  min="1"
                  :max="current.capacity"
                  placeholder="Ex.: 25"
                  required
                /><button class="primary" type="submit">
                    Solicitar reserva <ArrowRight size="16" />
                  </button>
                </form>
                <p v-if="bookingMessage" class="feedback" role="status">
                  {{ bookingMessage }}
                </p>
              </section>
            </div>
            <div v-else class="empty">
              <CalendarDays />
              <h2>Nenhum espaço disponível para consultar</h2>
              <p>Conecte-se à API e cadastre ou carregue espaços para visualizar a disponibilidade.</p>
            </div>
          </template>
          <template v-if="page === 'home' && profile !== 'Voluntário'">
            <div class="page-heading">
              <div>
                <span class="eyebrow">{{
                  profile === "Gestor"
                    ? "GESTÃO INSTITUCIONAL"
                    : "GESTÃO DOS MEUS AMBIENTES"
                }}</span>
                <h1>
                  {{
                    profile === "Gestor"
                      ? "Visão geral"
                      : "Painel do responsável"
                  }}<span class="green">.</span>
                </h1>
                <p>
                  {{
                    profile === "Gestor"
                      ? "Acompanhe a utilização, as reservas e a governança dos espaços da AGENDIX."
                      : "Organize a agenda e autorize a utilização dos espaços sob sua responsabilidade."
                  }}
                </p>
              </div>
              <button
                class="primary"
                @click="
                  page = profile === 'Gestor' ? 'reports' : 'reservations'
                "
              >
                {{
                  profile === "Gestor"
                    ? "Ver indicadores"
                    : "Analisar solicitações"
                }}
                <ArrowUpRight size="18" />
              </button>
            </div>
            <div class="stats">
              <button
                @click="
                  page = 'spaces';
                  onlyFavorites = false;
                "
              >
                <span class="stat-icon"><Building2 /></span
                ><span
                  ><small>{{
                    profile === "Gestor"
                      ? "Espaços cadastrados"
                      : "Espaços sob minha responsabilidade"
                  }}</small
                  ><strong>{{ visibleSpaces.length }}</strong></span
                ></button
              ><button
                @click="
                  page = 'reservations';
                  statusFilter = 'Pendente';
                "
              >
                <span class="stat-icon"><Clock3 /></span
                ><span
                  ><small>Aguardando aprovação</small
                  ><strong
                    >{{ pending.length }} <em>solicitações</em></strong
                  ></span
                ></button
              ><button
                @click="
                  page = 'reservations';
                  statusFilter = 'Confirmada';
                "
              >
                <span class="stat-icon blue"><Check /></span
                ><span
                  ><small>Reservas confirmadas</small
                  ><strong>{{ confirmedForProfile }}</strong></span
                >
              </button>
            </div>
            <section class="management-panel">
              <div class="section-title">
                <div>
                  <span class="eyebrow">DECISÕES DA AGENDA</span>
                  <h2>Solicitações pendentes</h2>
                </div>
                <button
                  class="text-button"
                  @click="
                    page = 'reservations';
                    statusFilter = 'Todos';
                  "
                >
                  Ver todas <ArrowRight size="16" />
                </button>
              </div>
              <div v-for="r in pending" :key="r.id" class="request-row">
                <div>
                  <img
                    class="reservation-photo"
                    :src="spaces.find((s) => s.id === r.space)?.image"
                    :alt="spaceName(r.space)"
                  />
                  <h3>{{ r.activity }}</h3>
                  <p v-if="r.attendees">Pessoas previstas: {{ r.attendees }}</p>
                  <p v-if="r.notes">Observações: {{ r.notes }}</p>
                  <p>
                    {{ spaceName(r.space) }} · {{ shortDate(r.date) }} ·
                    {{ reservationTime(r) }}
                  </p>
                  <small>Solicitante: {{ r.owner }}</small>
                </div>
                <div class="row-actions">
                  <button
                    class="secondary"
                    @click="changeStatus(r, 'Recusada')"
                  >
                    Recusar</button
                  ><button
                    class="primary"
                    @click="changeStatus(r, 'Confirmada')"
                  >
                  <div class="row-actions" v-if="profile === 'Responsável pelo Espaço'"></div>
                    Aprovar <Check size="15" />
                  </button>
                </div>
              </div>
              <p v-if="!pending.length">
                Todas as solicitações foram analisadas.
              </p>
            </section>
            <section v-if="profile === 'Gestor'" class="management-panel">
              <div class="section-title">
                <h2>Utilização por espaço</h2>
                <span class="muted">Reservas confirmadas</span>
              </div>
              <div v-for="s in usage" :key="s.id" class="usage-row">
                <span>{{ s.name }}</span>
                <div class="usage-track">
                  <i :style="{ width: percentage(s.total) }"></i>
                </div>
                <strong>{{ s.total }}</strong>
              </div>
            </section>
            <section v-else class="management-panel">
              <h2>Meus ambientes</h2>
              <div class="managed-spaces">
                <button
                  v-for="s in visibleSpaces"
                  :key="s.id"
                  @click="availability(s)"
                >
                  <img :src="s.image" :alt="s.name" /><span
                    ><strong>{{ s.name }}</strong
                    ><small
                      >{{ s.floor }} · {{ s.capacity }} pessoas</small
                    ></span
                  ><ArrowRight size="18" />
                </button>
              </div>
            </section>
          </template>
          <template v-if="page === 'reservations'">
            <div class="page-heading">
              <div>
                <span class="eyebrow">ACOMPANHAMENTO DA AGENDA</span>
                <h1>
                  {{
                    profile === "Voluntário"
                      ? "Minhas reservas"
                      : profile === "Gestor"
                        ? "Reservas globais"
                        : "Solicitações dos meus espaços"
                  }}<span class="green">.</span>
                </h1>
                <p>
                  {{
                    profile === "Voluntário"
                      ? "Acompanhe suas solicitações e os próximos encontros."
                      : "Consulte responsáveis, atividades e situação de cada reserva."
                  }}
                </p>
              </div>
              <button
                v-if="profile === 'Voluntário'"
                class="primary"
                @click="
                  page = 'spaces';
                  onlyFavorites = false;
                "
              >
                Encontrar espaço <ArrowRight size="17" />
              </button>
            </div>
            <div v-if="profile === 'Voluntário'" class="tabs">
              <button
                v-for="tab in ['Ativas', 'Histórico']"
                :key="tab"
                :aria-pressed="reservationTab === tab"
                :class="{ selected: reservationTab === tab }"
                @click="reservationTab = tab"
              >
                {{ tab }}
              </button>
            </div>
            <div v-else class="tabs">
              <button
                v-for="s in [
                  'Todos',
                  'Pendente',
                  'Confirmada',
                  'Recusada',
                  'Cancelada',
                ]"
                :key="s"
                :class="{ selected: statusFilter === s }"
                @click="statusFilter = s"
              >
                {{ s }}
              </button>
            </div>
            <div class="management-panel">
              <div v-for="r in shownRecords" :key="r.id" class="request-row">
                <div>
                  <img
                    class="reservation-photo"
                    :src="spaces.find((s) => s.id === r.space)?.image"
                    :alt="spaceName(r.space)"
                  />
                  <h3>{{ r.activity }}</h3>
                  <p v-if="r.notes">Observações: {{ r.notes }}</p>
                  <p>
                    {{ spaceName(r.space) }} · {{ shortDate(r.date) }} ·
                    {{ reservationTime(r) }}
                  </p>
                  <small v-if="profile !== 'Voluntário'"
                    >Responsável pela reserva: {{ r.owner }}</small
                  >
                </div>
                <div class="row-actions">
                  <span class="reservation-status" :class="r.status">{{
                    r.status
                  }}</span><template
                    v-if="profile === 'Responsável pelo Espaço' && r.status === 'Pendente'"
                    ><button
                      class="secondary"
                      @click="changeStatus(r, 'Recusada')"
                    >
                      Recusar</button
                    ><button
                      class="primary"
                      @click="changeStatus(r, 'Confirmada')"
                    >
                      Aprovar
                    </button></template
                  ><button
                    v-if="
                      ['Pendente', 'Confirmada'].includes(r.status) &&
                      profile !== 'Responsável pelo Espaço'
                    "
                    class="secondary"
                    @click="changeStatus(r, 'Cancelada')"
                  >
                    Cancelar
                  </button>
                </div>
              </div>
              <div v-if="!shownRecords.length" class="empty">
                <CalendarDays />
                <h2>Nenhuma reserva por aqui</h2>
                <p>As reservas desta seleção aparecerão aqui.</p>
              </div>
            </div>
          </template>
          <template v-if="page === 'reports' && profile === 'Gestor'">
            <div class="page-heading">
              <div>
                <span class="eyebrow">RELATÓRIOS E ANÁLISES</span>
                <h1>Indicadores de utilização<span class="green">.</span></h1>
                <p>
                  Visão consolidada dos registros de reserva da instituição.
                </p>
              </div>
              <button class="primary" @click="exportReport">
                Exportar relatório CSV <ArrowUpRight size="18" />
              </button>
            </div>
            <div class="stats">
              <button>
                <span class="stat-icon"><CalendarDays /></span
                ><span
                  ><small>Volume de reservas</small
                  ><strong>{{ records.length }}</strong></span
                ></button
              ><button>
                <span class="stat-icon"><Check /></span
                ><span
                  ><small>Reservas confirmadas</small
                  ><strong>{{ confirmed }}</strong></span
                ></button
              ><button>
                <span class="stat-icon"><X /></span
                ><span
                  ><small>Taxa de cancelamento</small
                  ><strong>{{ cancellationRate }}%</strong></span
                >
              </button>
            </div>
            <section class="management-panel">
              <h2>Reservas confirmadas por ambiente</h2>
              <p>Distribuição do uso entre os espaços cadastrados.</p>
              <div v-for="s in usage" :key="s.id" class="usage-row">
                <span>{{ s.name }}</span>
                <div class="usage-track">
                  <i :style="{ width: percentage(s.total) }"></i>
                </div>
                <strong>{{ s.total }}</strong>
              </div>
            </section>
            <section class="management-panel">
              <h2>Horários de maior utilização</h2>
              <div v-for="i in 6" :key="i" class="usage-row">
                <span>{{ timeLabel(i - 1) }}</span>
                <div class="usage-track">
                  <i :style="{ width: percentage(countByTime(i - 1)) }"></i>
                </div>
                <strong>{{ countByTime(i - 1) }}</strong>
              </div>
            </section>
          </template>
          <Admin
            v-if="page === 'admin' && profile === 'Gestor'"
            :current-user-id="userId"
          />
          <History v-if="page === 'history' && profile === 'Gestor'" />
          <footer class="content-footer">
            <span>AGENDIX</span
            ><span>Mais organização. Mais eficiência. Mais pessoas.</span>
          </footer>
        </main>
      </div>
    </template>
  </div>
</template>
