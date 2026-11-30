<script setup>
import Dashboard from "./Dashboard.vue";
import { ref, reactive, computed, watch, nextTick, onMounted } from "vue";
import {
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
import * as api from "./api";
import { toSpace, toRecord, toNotification, PROFILE_LABEL } from "./adapters";
import clinicPhoto from "./assets/cresendo.png";
import brandWordmark from "./assets/cresendo-wordmark.png";
import Admin from "./Admin.vue";
import History from "./History.vue";

const previewSpace =
  import.meta.env.DEV &&
  new URLSearchParams(window.location.search).get("preview") === "create-space";
const previewMode = new URLSearchParams(window.location.search).get("preview") === "ui";
const page = ref(previewMode ? "home" : previewSpace ? "create-space" : "login");
const sidebarOpen = ref(false);
const profile = ref(previewMode || previewSpace ? "Gestor" : "Profissional");
const userPermissions = ref([]);
const hasPermission = (permission) => userPermissions.value.includes(permission);
const isEmployee = computed(() => profile.value === "Funcionário autorizado");
const canViewSpaces = computed(() => ["Gestor", PROFILE_LABEL.responsavel, PROFILE_LABEL.voluntario].includes(profile.value) || hasPermission("spaces.view") || hasPermission("spaces.manage"));
const canManageSpaces = computed(() => profile.value === "Gestor" || hasPermission("spaces.manage"));
const canCreateBookings = computed(() => [PROFILE_LABEL.voluntario, PROFILE_LABEL.responsavel].includes(profile.value) || hasPermission("bookings.create"));
const canViewBookings = computed(() => ["Gestor", PROFILE_LABEL.responsavel].includes(profile.value) || ["bookings.view", "bookings.review", "bookings.cancel", "bookings.people.view"].some(hasPermission));
const canViewOwnBookings = computed(() => profile.value === "Profissional" || (isEmployee.value && hasPermission("bookings.create")));
const canViewRoomPeople = computed(() => ["Gestor", "Responsável pelo Espaço"].includes(profile.value) || hasPermission("bookings.people.view"));
const canDashboard = computed(() => ["Gestor", "Responsável pelo Espaço"].includes(profile.value) || hasPermission("dashboard.view"));
const canAdministerUsers = computed(() => profile.value === "Gestor");
const canReports = computed(() => profile.value === "Gestor" || hasPermission("reports.view"));
const canReviewBookings = computed(() => profile.value === "Responsável pelo Espaço" || hasPermission("bookings.review"));
const canCancelBookings = computed(() => ["Profissional", "Responsável pelo Espaço"].includes(profile.value) || hasPermission("bookings.cancel"));
const name = ref(previewMode ? "Prévia Cresendo" : "");
const email = ref("");
const password = ref("");
const error = ref("");
const showPassword = ref(false);
const light = ref(true);
const query = ref("");
const category = ref("Todos");
const capacity = ref(0);
const equipment = ref("Todos");
const onlyFavorites = ref(false);
const selected = ref(null);
const selectedSlot = ref(null);
const startTime = ref("");
const endTime = ref("");
const date = ref(new Date().toLocaleDateString("en-CA"));
const activity = ref("");
const bookingMessage = ref("");
const statusFilter = ref("Todos");
const favorites = ref(loadData("cresendo-favorites", []));
// Dados que agora vêm da API (o protótipo guardava tudo no localStorage)
const spaces = reactive([]);
if (previewMode) {
  spaces.push(
    ...["Sala Ninho", "Sala Florecer", "Sala Aurora"].map((room, index) =>
      toSpace({ id: `preview-${index + 1}`, name: room, category: "sala_de_aula" }),
    ),
  );
}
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
    name: "", category: "", description: "", capacity: "",
    responsibleId: "", location: "", amenities: [], days: [], opensAt: "", closesAt: "",
    minAdvanceDays: "", maxDurationHours: "", requiresApproval: null, isActive: false,
  };
}

const spaceForm = reactive(emptySpaceForm());
const responsibleOptions = ref([]);
const amenityOptions = ref([]);
const spaceFormErrors = ref({});
const spaceFormMessage = ref("");
const savingSpace = ref(false);
const editingSpaceId = ref(null);
const equipmentOptions = computed(() => [...new Set(spaces.flatMap((space) => space.equipment))].sort());

function handleSidebarLogo() {
  page.value = canDashboard.value || profile.value === "Profissional" ? "home" : canViewSpaces.value ? "spaces" : canViewBookings.value || canViewOwnBookings.value ? "reservations" : "notifications";
}

function showSidebar() {
  if (!window.matchMedia("(max-width: 800px)").matches) sidebarOpen.value = true;
}

function hideSidebar() {
  if (!window.matchMedia("(max-width: 800px)").matches) sidebarOpen.value = false;
}
const availabilityData = ref(null);
const availabilityError = ref("");
const savingBooking = ref(false);
function loadData(key, initialValue) {
  const saved = localStorage.getItem(key);
  if (!saved) return initialValue;
  try {
    return JSON.parse(saved);
  } catch {
    return initialValue;
  }
}

const visibleSpaces = computed(() => {
  if (profile.value === "Responsável pelo Espaço" || isEmployee.value) {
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
  if (profile.value === "Profissional")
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

const reportSummary = ref(null);
const reportOccupancy = ref([]);
const reportError = ref("");
const reportLoading = ref(false);
const reportFilters = reactive({
  from: new Date(new Date().getFullYear(), new Date().getMonth(), 1).toLocaleDateString("en-CA"),
  to: new Date().toLocaleDateString("en-CA"),
  space_id: "",
  status: "",
});
const reportConfirmed = computed(() => reportSummary.value?.by_status.confirmada ?? null);
const cancellationRate = computed(() => {
  const summary = reportSummary.value;
  if (!summary?.total) return 0;
  return Math.round(((summary.by_status.cancelada ?? 0) / summary.total) * 100);
});

const usage = computed(() => {
  return spaces.map((space) => ({
    id: space.id,
    name: space.name,
    total: records.value.filter((record) => record.space === space.id && record.status === "Confirmada").length,
  }));
});
const reportUsage = computed(() => reportOccupancy.value.map((row, index) => ({ id: index, name: row.space, total: row.bookings })));

// A API fornece os intervalos livres e ocupados segundo o funcionamento real do espaço.
const slots = computed(() => {
  const occupied = availabilityData.value?.occupied ?? [];
  const free = availabilityData.value?.free_slots ?? [];
  return [
    ...free.map((slot) => ({ ...slot, busy: false })),
    ...occupied.map((slot) => ({ ...slot, busy: true })),
  ].sort((a, b) => a.start_time.localeCompare(b.start_time));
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

function percentage(total, rows = usage.value) {
  const maxTotal = Math.max(1, ...rows.map((space) => space.total));
  return (total / maxTotal) * 100 + "%";
}

async function login() {
  if (previewMode) return;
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
  if (previewMode) return;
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
  userPermissions.value = user.permissions ?? [];
  password.value = "";
  onlyFavorites.value = false;
  query.value = "";
  category.value = "Todos";
  capacity.value = 0;
  equipment.value = "Todos";
  statusFilter.value = "Todos";
  await loadAll();
  page.value = canDashboard.value || profile.value === "Profissional" ? "home" : canViewSpaces.value ? "spaces" : canViewBookings.value || canViewOwnBookings.value ? "reservations" : "notifications";
}

async function logout() {
  if (previewMode) {
    window.location.href = window.location.pathname;
    return;
  }
  await api.logout();
  records.value = [];
  notifications.value = [];
  spaces.splice(0, spaces.length);
  pendingProfiles.value = [];
  availabilityData.value = null;
  userId.value = null;
  userPermissions.value = [];
  loadError.value = "";
  email.value = "";
  password.value = "";
  page.value = "login";
}

async function loadSpaces() {
  if (previewMode) return;
  const response = await api.spaces({ per_page: 100 });
  const mapped = response.data.map(toSpace);
  const enriched = await Promise.all(mapped.map(async (space) => {
    if (!space.active || !space.configured || space.theme === "ambiente") return space;
    try {
      const result = await api.nextAvailability(space.id);
      return { ...space, nextAvailable: result.data.next_available, nextAvailabilityChecked: true };
    } catch {
      return { ...space, nextAvailabilityError: true };
    }
  }));
  spaces.splice(0, spaces.length, ...enriched);
}

function nextAvailabilityLabel(space) {
  if (!space.configured || !space.active) return "Após configuração e ativação";
  if (space.nextAvailabilityError) return "Não foi possível consultar";
  if (!space.nextAvailabilityChecked) return "Consulte a agenda";
  if (!space.nextAvailable) return "Sem faixa livre nos próximos 365 dias";
  const date = new Date(`${space.nextAvailable.date}T12:00:00`).toLocaleDateString("pt-BR", { day: "2-digit", month: "short" });
  return `${date}, a partir de ${space.nextAvailable.start_time}`;
}

async function openSpaceForm(space = null) {
  if (!canManageSpaces.value) return;
  if (previewMode) {
    spaceFormMessage.value = "A configuração de ambientes exige conexão com a API.";
    return;
  }
  Object.assign(spaceForm, emptySpaceForm());
  editingSpaceId.value = space?.id ?? null;
  spaceFormErrors.value = {};
  spaceFormMessage.value = "";
  page.value = "create-space";
  await loadSpaceFormOptions();
  if (space) {
    try {
      const response = await api.space(space.id);
      const value = response.data;
      Object.assign(spaceForm, {
        name: value.name, category: value.category ?? "", description: value.description ?? "",
        capacity: value.capacity ?? "", responsibleId: value.responsible?.id ?? "",
        location: value.location ?? "", amenities: (value.amenities ?? []).map((item) => item.id),
        days: value.available_days ?? [], opensAt: value.opens_at ?? "", closesAt: value.closes_at ?? "",
        minAdvanceDays: value.min_advance_days ?? "", maxDurationHours: value.max_duration_hours ?? "",
        requiresApproval: value.requires_approval, isActive: value.is_active,
      });
    } catch (e) {
      spaceFormMessage.value = api.errorMessage(e);
    }
  }
}

// Responsáveis ativos e equipamentos (com id) para os seletores do formulário
async function loadSpaceFormOptions() {
  if (previewSpace) return;
  try {
    const [roomManagers, employees, items] = await Promise.all([
      api.users({ profile: "responsavel", status: "ativos", per_page: 100 }),
      api.users({ profile: "funcionario", status: "ativos", per_page: 100 }),
      api.amenities(),
    ]);
    responsibleOptions.value = [...roomManagers.data, ...employees.data];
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
  if (!canManageSpaces.value || savingSpace.value) return;
  const errors = {};
  if (!spaceForm.name.trim()) errors.name = "Informe o nome do espaço.";
  if (!spaceForm.category) errors.category = "Escolha uma categoria.";
  if (!Number.isInteger(Number(spaceForm.capacity)) || Number(spaceForm.capacity) < 1) errors.capacity = "Informe uma capacidade válida.";
  if (!spaceForm.responsibleId) errors.responsibleId = "Escolha o responsável pelo espaço.";
  if (!spaceForm.location.trim()) errors.location = "Informe a localização do espaço.";
  if (!spaceForm.opensAt || !spaceForm.closesAt || spaceForm.closesAt <= spaceForm.opensAt) errors.hours = "O fechamento deve ser posterior à abertura.";
  if (!spaceForm.days.length) errors.days = "Marque ao menos um dia de funcionamento.";
  if (!Number.isInteger(Number(spaceForm.minAdvanceDays)) || Number(spaceForm.minAdvanceDays) < 0) errors.minAdvanceDays = "Informe uma antecedência válida.";
  if (!Number.isInteger(Number(spaceForm.maxDurationHours)) || Number(spaceForm.maxDurationHours) < 1) errors.maxDurationHours = "Informe uma duração válida.";
  if (typeof spaceForm.requiresApproval !== "boolean") errors.requiresApproval = "Defina se as reservas exigem aprovação.";
  spaceFormErrors.value = errors;
  spaceFormMessage.value = "";
  if (Object.keys(errors).length) return;

  if (previewSpace) {
    spaceFormMessage.value = "Prévia: validação concluída. Nenhum dado foi enviado.";
    return;
  }

  savingSpace.value = true;
  try {
    // `location` guarda apenas o endereço confirmado pela administração.
    const payload = {
      name: spaceForm.name.trim(),
      category: spaceForm.category,
      description: spaceForm.description.trim() || null,
      capacity: Number(spaceForm.capacity),
      location: spaceForm.location.trim(),
      responsible_id: Number(spaceForm.responsibleId),
      amenities: spaceForm.amenities, // ids dos equipamentos
      available_days: [...spaceForm.days].sort((a, b) => a - b), // 1 = segunda ... 7 = domingo
      opens_at: spaceForm.opensAt,
      closes_at: spaceForm.closesAt,
      min_advance_days: Number(spaceForm.minAdvanceDays),
      max_duration_hours: Number(spaceForm.maxDurationHours),
      requires_approval: spaceForm.requiresApproval,
      is_active: spaceForm.isActive,
    };
    if (editingSpaceId.value) await api.updateSpace(editingSpaceId.value, payload);
    else await api.createSpace(payload);
    await loadSpaces();
    page.value = "spaces";
    onlyFavorites.value = false;
    query.value = "";
    category.value = "Todos";
    showResult(editingSpaceId.value ? "Espaço atualizado com sucesso." : "Espaço cadastrado com sucesso.", false);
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
  if (previewMode) return;
  if (canViewBookings.value) {
    const response = await api.recentBookings({ per_page: 200 });
    records.value = response.data.map((b) => toRecord(b));
  } else if (canViewOwnBookings.value) {
    const response = await api.myBookings({ per_page: 100 });
    records.value = response.data.map((b) => toRecord(b, name.value));
  } else {
    records.value = [];
  }
}

async function loadAll() {
  if (previewMode) return;
  loadError.value = "";
  try {
    if (canViewSpaces.value) await loadSpaces(); // espaços primeiro: as listas de reservas dependem deles
    await loadRecords();
    await loadNotifications();
  } catch (e) {
    loadError.value = api.errorMessage(e);
  }
}

async function loadAvailability() {
  availabilityData.value = null;
  availabilityError.value = "";
  if (previewMode || !current.value || !date.value) return;
  try {
    const response = await api.availability(current.value.id, date.value);
    availabilityData.value = response.data;
  } catch (e) {
    availabilityError.value = api.errorMessage(e);
  }
}

function favorite(id) {
  if (favorites.value.includes(id)) {
    favorites.value = favorites.value.filter((favoriteId) => favoriteId !== id);
  } else {
    favorites.value.push(id);
  }
  localStorage.setItem("cresendo-favorites", JSON.stringify(favorites.value));
}

function availability(space) {
  selected.value = space.id;
  selectedSlot.value = null;
  startTime.value = "";
  endTime.value = "";
  bookingMessage.value = "";
  page.value = "details";
}

async function changeStatus(reservation, status) {
  if (previewMode) return;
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

function changeDate() {
  selectedSlot.value = null;
  startTime.value = "";
  endTime.value = "";
  bookingMessage.value = "";
}

async function requestBooking() {
  if (previewMode) {
    bookingMessage.value = "Criar reservas exige conexão com a API.";
    return;
  }
  bookingMessage.value = "";
  if (savingBooking.value) return;
  if (selectedSlot.value === null || !startTime.value || !endTime.value || !activity.value.trim()) return;
  const selectedRange = slots.value[selectedSlot.value];
  const start = toMinutes(startTime.value);
  const end = toMinutes(endTime.value);
  if (!selectedRange || selectedRange.busy || start < toMinutes(selectedRange.start_time) || end > toMinutes(selectedRange.end_time) || end <= start) {
    bookingMessage.value = "O horário de término deve ser depois do início.";
    showResult(bookingMessage.value, true);
    return;
  }
  if (end - start > Number(current.value.maxDurationHours) * 60) {
    bookingMessage.value = `A reserva pode durar no máximo ${current.value.maxDurationHours} hora(s).`;
    showResult(bookingMessage.value, true);
    return;
  }

  if (!Number.isInteger(Number(attendees.value)) || Number(attendees.value) < 1) {
    bookingMessage.value = "Informe quantas pessoas vão usar o espaço.";
    showResult(bookingMessage.value, true);
    return;
  }

  savingBooking.value = true;
  try {
    const response = await api.createBooking({
      space_id: current.value.id,
      date: date.value,
      start_time: startTime.value,
      end_time: endTime.value,
      activity: activity.value.trim(),
      attendees: Number(attendees.value),
    });
    selectedSlot.value = null;
    startTime.value = "";
    endTime.value = "";
    activity.value = "";
    attendees.value = null;
    bookingMessage.value =
      response.data.status === "pendente"
        ? "Solicitação enviada. Acompanhe o status em suas reservas."
        : "Reserva confirmada. Consulte os detalhes em suas reservas.";
    showResult(bookingMessage.value, false);
    await Promise.all([loadRecords(), loadAvailability(), loadNotifications()]);
  } catch (e) {
    bookingMessage.value = api.errorMessage(e);
    showResult(bookingMessage.value, true);
    if (e.status === 409) {
      selectedSlot.value = null;
      startTime.value = "";
      endTime.value = "";
      await loadAvailability(); // alguém reservou antes: atualiza os horários
    }
  } finally {
    savingBooking.value = false;
  }
}

async function exportReport() {
  if (previewMode) return;
  try {
    await api.downloadReport("reservas", { ...reportFilters, per_page: undefined });
  } catch (e) {
    showResult(api.errorMessage(e), true);
  }
}

async function loadReportData() {
  if (previewMode) return;
  reportLoading.value = true;
  reportError.value = "";
  try {
    const filters = { from: reportFilters.from, to: reportFilters.to, space_id: reportFilters.space_id || undefined };
    const [bookings, occupancy] = await Promise.all([
      api.reportPreview("reservas", { ...filters, status: reportFilters.status || undefined, per_page: 1 }),
      api.reportPreview("ocupacao", filters),
    ]);
    reportSummary.value = bookings.data.summary;
    reportOccupancy.value = occupancy.data.rows;
  } catch (e) {
    reportError.value = api.errorMessage(e);
    reportSummary.value = null;
    reportOccupancy.value = [];
  } finally {
    reportLoading.value = false;
  }
}

const attendees = ref(null);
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
watch(page, (value) => {
  if (previewMode) return;
  if (!userId.value) return;
  if (value === "notifications") loadNotifications();
  // Voltou para o início ou para as solicitações: traz as reservas mais recentes
  if (["home", "reservations"].includes(value)) loadRecords().catch(() => {});
  if (value === "reports") loadReportData();
});

async function loadNotifications() {
  if (previewMode) return;
  try {
    const response = await api.notifications({ per_page: 50 });
    notifications.value = response.data.map(toNotification);
  } catch {
    /* mantém a lista que já estava na tela */
  }
}

async function readNotifications() {
  if (previewMode) return;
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
  if (previewSpace || previewMode) return;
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
          ><img class="brand-wordmark" :src="brandWordmark" alt="Cresendo" /></a
        ><span>GESTÃO DE ESPAÇOS <i> / </i> CRESENDO</span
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
          <img class="login-brand-image" :src="clinicPhoto" alt="Identidade visual da Clínica Cresendo: árvore com duas crianças e o nome Cresendo." />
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
            <a class="secondary wide preview-login-link" href="?preview=ui">Navegar sem API · prévia visual</a>
          </form>
        </section>
      </main>
      <footer class="auth-bottom">
        CRESENDO
        <span>Espaços organizados para um cuidado melhor.</span>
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
            v-if="canDashboard || profile === 'Profissional'"
            :class="{ active: page === 'home' }"
            @click="
              page = 'home';
              onlyFavorites = false;
            "
          >
            <House /> Início</button
          ><button
            v-if="canViewSpaces"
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
            v-if="canViewSpaces"
            :class="{ active: page === 'calendar' }"
            @click="page = 'calendar'"
          >
            <CalendarDays /> Disponibilidade</button
          ><button
            v-if="profile === 'Profissional'"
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
            v-if="canViewBookings || canViewOwnBookings"
            :class="{ active: page === 'reservations' }"
            @click="page = 'reservations'"
          >
            <CalendarDays />
            {{
              profile === "Profissional"
                ? "Minhas reservas"
                : profile === "Gestor"
                  ? "Reservas globais"
                  : "Solicitações"
            }}</button
          ><template v-if="canReports"
            ><button
              v-if="canReports"
              :class="{ active: page === 'reports' }"
              @click="page = 'reports'"
            >
              <Monitor /> Relatórios e indicadores</button
            ></template
          ><template v-if="canAdministerUsers"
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
          <a class="brand topbar-brand" href="#" aria-label="Cresendo — ir para Início" @click.prevent="handleSidebarLogo"><img class="brand-wordmark" :src="brandWordmark" alt="" /></a>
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
          <aside v-if="previewMode" class="preview-banner" role="status">
            Prévia visual sem backend: navegue pelas telas. Reservas, disponibilidade e configurações dependem da API; nenhum dado demonstrativo foi criado.
          </aside>
          <p v-if="loadError" class="error" role="alert">{{ loadError }}</p>
          <section v-if="page === 'home' && previewMode" class="preview-home">
            <div class="page-heading">
              <div><span class="eyebrow">AMBIENTES CRESENDO</span><h1>Bem-vindo à prévia<span class="green">.</span></h1><p>Explore a interface e os ambientes oficiais do sistema.</p></div>
            </div>
            <div class="cards home-cards">
              <button v-for="space in spaces" :key="space.id" class="space-card preview-room-card" :class="`room-${space.theme}`" :style="{ '--space-accent': space.color }" @click="page = 'spaces'; selected = space.id">
                <div class="card-image"><img :src="space.image" :alt="`Ilustração de ${space.name}`" /></div>
                <div class="card-body"><div class="card-title"><h3>{{ space.name }}</h3><span class="space-status">Prévia visual</span></div><p>Capacidade e configuração: disponíveis pela API.</p><span class="card-cta">Explorar ambiente <ArrowRight size="16" /></span></div>
              </button>
            </div>
          </section>
          <Dashboard
            v-if="page === 'home' && !previewMode && profile !== 'Profissional' && canDashboard"
            :spaces="visibleSpaces"
            :records="scopedRecords"
            :profile="profile"
            :can-room-details="canViewRoomPeople"
            :can-booking-calendar="canViewBookings"
          /><template v-if="page === 'home' && !previewMode && profile === 'Profissional'">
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
              <img class="hero-clinic-photo" :src="clinicPhoto" alt="Identidade visual da Clínica Cresendo." />
              <div>
                <span class="eyebrow"
                  >CONECTAR · COMPARTILHAR · TRANSFORMAR</span
                >
                <h2>Suas ideias merecem<br />o espaço certo.</h2>
                <p>
                  Conheça nossos ambientes e planeje<br />sua próxima atividade
                  no Cresendo.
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
                :class="`room-${s.theme}`"
                :style="{ '--space-accent': s.color }"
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
                    <Users size="15" /> {{ s.capacity ? `Até ${s.capacity} pessoas` : 'Capacidade a configurar' }}
                    <span>·</span> {{ s.floor }}
                  </p>
                  <span class="space-status" :class="{ pending: !s.configured, inactive: s.configured && !s.active }">{{ !s.configured ? 'Configuração pendente' : s.active ? 'Ativo' : 'Inativo' }}</span>
                  <p class="next-availability"><CalendarDays size="14" /> Próxima disponibilidade: {{ nextAvailabilityLabel(s) }} <button class="inline-link" @click="selected = s.id; page = 'calendar'">abrir agenda</button></p>
                  <div class="equipment">
                    <span v-for="e in s.equipment.slice(0, 2)" :key="e">{{
                      e
                    }}</span>
                  </div>
                  <button class="card-cta" @click="availability(s)">
                    Ver detalhes <ArrowRight size="16" />
                  </button>
                  <button class="secondary card-agenda" @click="selected = s.id; page = 'calendar'">Abrir agenda</button>
                  <button v-if="canManageSpaces" class="text-button" @click="openSpaceForm(s)">Configurar espaço</button>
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
                <button v-if="canManageSpaces && !onlyFavorites" class="primary" @click="openSpaceForm"><Plus size="17" /> Cadastrar espaço</button>
              </div>
            </div>
            <section class="filters">
              <div class="search"><Search size="19" /><input v-model="query" aria-label="Buscar espaço" placeholder="Buscar por nome do espaço..." /><button v-if="query" class="icon" @click="query = ''" aria-label="Limpar busca"><X size="16" /></button></div>
              <label><Users size="16" /><select v-model.number="capacity" aria-label="Capacidade mínima"><option :value="0">Todas as capacidades</option><option :value="25">25 pessoas ou mais</option><option :value="50">50 pessoas ou mais</option><option :value="100">100 pessoas ou mais</option></select></label>
              <label><SlidersHorizontal size="16" /><select v-model="equipment" aria-label="Equipamento"><option>Todos</option><option v-for="e in equipmentOptions" :key="e">{{ e }}</option></select></label>
            </section>
            <div class="tabs"><button v-for="c in ['Todos', 'Salas', 'Auditórios', 'Quadras', 'Laboratórios', 'Outros']" :key="c" :class="{ selected: category === c }" @click="category = c">{{ c }} <small>{{ c === 'Todos' ? spaces.length : spaces.filter(s => s.category === c).length }}</small></button></div>
            <div v-if="filtered.length" class="cards">
              <article v-for="s in filtered" :key="s.id" class="space-card" :class="`room-${s.theme}`" :style="{ '--space-accent': s.color }">
                <div class="card-image"><img :src="s.image" :alt="`Ilustração de ${s.name}`" /><span class="image-category">{{ s.category }}</span><button v-if="profile === 'Profissional'" class="favorite" :class="{ saved: favorites.includes(s.id) }" @click="favorite(s.id)" :aria-label="`Alternar favorito ${s.name}`" :aria-pressed="favorites.includes(s.id)"><Heart size="18" /></button></div>
                <div class="card-body"><div class="card-title"><h3>{{ s.name }}</h3><span class="space-status">{{ previewMode ? 'Prévia visual' : !s.configured ? 'Configuração pendente' : s.active ? 'Ativo' : 'Inativo' }}</span></div><p v-if="previewMode">Capacidade, situação e equipamentos são carregados pela API.</p><template v-else><p><Users size="14" /> {{ s.capacity ? `Até ${s.capacity} pessoas` : 'Capacidade a configurar' }}</p><p><MapPin size="14" /> {{ s.floor }}</p><p class="next-availability"><CalendarDays size="14" /> Próxima disponibilidade: {{ nextAvailabilityLabel(s) }} <button class="inline-link" @click="selected = s.id; page = 'calendar'">abrir agenda</button></p><div class="equipment"><span v-for="e in s.equipment" :key="e">{{ e }}</span></div></template><div class="card-actions"><button class="card-cta" @click="previewMode ? (selected = s.id, page = 'details') : availability(s)">Ver detalhes <ArrowRight size="16" /></button><button class="secondary" @click="selected = s.id; page = 'calendar'">Abrir agenda</button><button v-if="profile === 'Gestor' && !previewMode" class="text-button" @click="openSpaceForm(s)">Configurar</button></div></div>
              </article>
            </div>
            <div v-else class="empty"><Search /><h2>Nenhum espaço encontrado</h2><p>Tente outra busca ou ajuste os filtros.</p><button class="primary" @click="query = ''; category = 'Todos'; capacity = 0; equipment = 'Todos'; onlyFavorites = false">Limpar filtros</button></div>
          </template>
              <template v-if="page === 'create-space' && canManageSpaces">
            <div class="page-heading">
              <div>
                <span class="eyebrow">GESTÃO DE AMBIENTES</span>
                <h1>{{ editingSpaceId ? 'Configurar espaço' : 'Cadastrar espaço' }}<span class="green">.</span></h1>
                <p>Preencha os dados confirmados pela administração antes de ativar a agenda.</p>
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
                    <input v-model="spaceForm.name" maxlength="120" placeholder="Nome do ambiente" :readonly="['Sala Ninho', 'Sala Florecer', 'Sala Aurora'].includes(spaceForm.name)" :aria-invalid="!!spaceFormErrors.name" />
                    <small v-if="spaceFormErrors.name" class="field-error">{{ spaceFormErrors.name }}</small>
                  </label>
                  <label class="form-field">Categoria <span class="required">*</span>
                    <select v-model="spaceForm.category">
                      <option value="" disabled>Selecione uma categoria</option>
                      <option value="sala_de_aula">Sala de aula</option>
                      <option value="auditorio">Auditório</option>
                      <option value="laboratorio">Laboratório</option>
                      <option value="quadra">Quadra</option>
                      <option value="outros">Outros</option>
                    </select>
                    <small v-if="spaceFormErrors.category" class="field-error">{{ spaceFormErrors.category }}</small>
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
                  <div><h2>Localização</h2><p>Informe a localização real do ambiente.</p></div>
                </div>
                <div class="form-grid">
                  <label class="form-field span-2">Localização <span class="required">*</span>
                    <input v-model="spaceForm.location" maxlength="255" placeholder="Informe a localização real do ambiente" :aria-invalid="!!spaceFormErrors.location" />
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
                    <small v-if="spaceFormErrors.requiresApproval" class="field-error">{{ spaceFormErrors.requiresApproval }}</small>
                    <small class="field-hint">Com "Sim", o responsável precisa aprovar cada solicitação. Com "Não", a reserva já nasce confirmada.</small>
                  </fieldset>
                  <label class="form-field span-2 equipment-option"><input v-model="spaceForm.isActive" type="checkbox" /> Espaço ativo e disponível para reservas</label>
                </div>
              </section>

              <p v-if="spaceFormMessage" :class="previewSpace ? 'feedback' : 'error'" :role="previewSpace ? 'status' : 'alert'">{{ spaceFormMessage }}</p>
              <div class="space-form-actions">
                <button type="button" class="secondary" :disabled="savingSpace" @click="cancelSpaceForm">{{ previewSpace ? 'Fechar prévia' : 'Cancelar' }}</button>
                <button type="submit" class="primary" :disabled="savingSpace">
                  <LoaderCircle v-if="savingSpace" class="spin" size="17" /><Save v-else size="17" />
                  {{ savingSpace ? 'Salvando...' : previewSpace ? 'Testar validação' : editingSpaceId ? 'Salvar configuração' : 'Salvar espaço' }}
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
              />
              <template v-if="previewMode">
                <span class="eyebrow">AMBIENTE CRESENDO</span>
                <h1>{{ current.name }}</h1>
                <p>Esta é uma visualização da interface. A descrição, capacidade, estrutura e situação serão carregadas da API.</p>
                <button class="secondary" @click="page = 'calendar'">Abrir agenda</button>
              </template>
              <template v-else><span class="eyebrow">{{ current.category }}</span>
              <h1>{{ current.name }}</h1>
              <p>{{ current.floor }}</p>
              <h2>Capacidade e estrutura</h2>
              <p>{{ current.capacity ? `Até ${current.capacity} pessoas` : 'Capacidade pendente de configuração administrativa.' }}</p>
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
              <button v-if="canCreateBookings"
                class="primary"
                @click="
                  page = 'booking';
                  selectedSlot = null;
                  bookingMessage = '';
                "
              >
                Solicitar reserva</button
              ><button class="secondary" @click="page = 'calendar'">
                Ver disponibilidade
              </button>
              </template>
            </div>
          </template>
          <template v-if="page === 'booking' && canCreateBookings">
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
              <p v-if="availabilityError" class="error" role="alert">{{ availabilityError }}</p>
              <p
                v-if="availabilityData && !availabilityData.available"
                class="error"
                role="status"
              >
                {{ availabilityData.message }}
              </p>
              <label
                >Intervalo disponível<select v-model="selectedSlot" required @change="startTime = slots[selectedSlot].start_time; endTime = ''">
                  <option :value="null" disabled>Selecione um horário</option>
                  <option v-for="(slot, i) in slots" :key="i" :value="i" :disabled="slot.busy">
                    {{ slot.start_time }} — {{ slot.end_time }}
                  </option>
                </select></label
              ><label>Horário de início<input type="time" v-model="startTime" required :min="selectedSlot !== null ? slots[selectedSlot].start_time : undefined" :max="selectedSlot !== null ? slots[selectedSlot].end_time : undefined" step="60" /></label>
              <label>Horário de término<input type="time" v-model="endTime" required :min="startTime || undefined" :max="selectedSlot !== null ? slots[selectedSlot].end_time : undefined" step="60" /></label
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
              ><button class="primary" :disabled="savingBooking || !!availabilityError">{{ savingBooking ? 'Enviando…' : 'Enviar solicitação' }}</button>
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
            <section v-if="previewMode" class="management-panel"><p>Notificações e lembretes são fornecidos pela API após autenticação.</p></section>
            <section v-else class="management-panel">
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
            <div v-if="current && previewMode" class="management-panel"><h2>{{ current.name }}</h2><p>A agenda e a disponibilidade são consultadas na API.</p></div>
            <div v-else-if="current" class="calendar-layout">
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
                      startTime = '';
                      endTime = '';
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
                      startTime = '';
                      endTime = '';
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
                    startTime = slot.start_time;
                    endTime = '';
                  "
                >
                  <span><Clock3 size="17" /> {{ slot.start_time }} — {{ slot.end_time }}</span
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
                      >{{ startTime }} ·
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
                  <label for="start-time">Horário de início</label>
                  <input id="start-time" type="time" v-model="startTime" :min="slots[selectedSlot].start_time" :max="slots[selectedSlot].end_time" step="60" required />
                  <label for="end-time">Horário de término</label>
                  <input id="end-time" type="time" v-model="endTime" :min="startTime || slots[selectedSlot].start_time" :max="slots[selectedSlot].end_time" step="60" required />
                  <label for="activity">Atividade / finalidade</label
                  ><input
                    id="activity"
                    v-model="activity"
                    placeholder="Ex.: Reunião de estudos"
                    required
                    maxlength="120"
                  /><small class="help">Use apenas finalidade logÃ­stica, sem nomes de crianÃ§as ou dados clÃ­nicos.</small><label for="attendees">Quantidade de pessoas</label
                ><input
                  id="attendees"
                  type="number"
                  v-model.number="attendees"
                  min="1"
                  :max="current.capacity"
                  placeholder="Ex.: 25"
                  required
                /><button class="primary" type="submit" :disabled="savingBooking || !!availabilityError">
                    {{ savingBooking ? 'Enviando…' : 'Solicitar reserva' }} <ArrowRight size="16" />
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
          <template v-if="page === 'home' && profile !== 'Profissional'">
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
                      ? "Acompanhe a utilização, as reservas e a gestão dos ambientes Cresendo."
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
          <section v-if="page === 'reservations' && previewMode" class="management-panel"><h2>Reservas</h2><p>Os agendamentos e os dados pessoais são carregados com autorização pela API.</p></section>
          <template v-if="page === 'reservations' && !previewMode">
            <div class="page-heading">
              <div>
                <span class="eyebrow">ACOMPANHAMENTO DA AGENDA</span>
                <h1>
                  {{
                    profile === "Profissional"
                      ? "Minhas reservas"
                      : profile === "Gestor"
                        ? "Reservas globais"
                        : "Solicitações dos meus espaços"
                  }}<span class="green">.</span>
                </h1>
                <p>
                  {{
                    profile === "Profissional"
                      ? "Acompanhe suas solicitações e os próximos encontros."
                      : "Consulte responsáveis, atividades e situação de cada reserva."
                  }}
                </p>
              </div>
              <button
                v-if="profile === 'Profissional'"
                class="primary"
                @click="
                  page = 'spaces';
                  onlyFavorites = false;
                "
              >
                Encontrar espaço <ArrowRight size="17" />
              </button>
            </div>
            <div v-if="profile === 'Profissional'" class="tabs">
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
                  <p>
                    {{ spaceName(r.space) }} · {{ shortDate(r.date) }} ·
                    {{ reservationTime(r) }}
                  </p>
                  <small v-if="profile !== 'Profissional'"
                    >Responsável pela reserva: {{ r.owner }}</small
                  >
                </div>
                <div class="row-actions">
                  <span class="reservation-status" :class="r.status">{{
                    r.status
                  }}</span><template
                  v-if="canReviewBookings && r.status === 'Pendente'"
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
                      canCancelBookings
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
          <section v-if="page === 'reports' && canReports && previewMode" class="management-panel"><h2>Relatórios e indicadores</h2><p>Os indicadores são calculados a partir dos registros persistidos e ficam disponíveis quando a API estiver conectada.</p></section>
          <template v-if="page === 'reports' && canReports && !previewMode">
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
            <section class="management-panel filters" aria-label="Filtros do relatório">
              <label>De<input type="date" v-model="reportFilters.from" /></label>
              <label>Até<input type="date" v-model="reportFilters.to" :min="reportFilters.from" /></label>
              <label>Espaço<select v-model="reportFilters.space_id"><option value="">Todos os espaços</option><option v-for="space in spaces" :key="space.id" :value="space.id">{{ space.name }}</option></select></label>
              <label>Status<select v-model="reportFilters.status"><option value="">Todos</option><option value="pendente">Pendente</option><option value="confirmada">Confirmada</option><option value="em_andamento">Em andamento</option><option value="recusada">Recusada</option><option value="cancelada">Cancelada</option></select></label>
              <button class="secondary" @click="loadReportData">Aplicar filtros</button>
            </section>
            <p v-if="reportError" class="error" role="alert">{{ reportError }}</p>
            <p v-else-if="reportLoading" class="feedback" role="status">Carregando relatório…</p>
            <div class="stats">
              <button>
                <span class="stat-icon"><CalendarDays /></span
                ><span
                  ><small>Volume de reservas</small
                  ><strong>{{ reportSummary?.total ?? '—' }}</strong></span
                ></button
              ><button>
                <span class="stat-icon"><Check /></span
                ><span
                  ><small>Reservas confirmadas</small
                  ><strong>{{ reportConfirmed ?? '—' }}</strong></span
                ></button
              ><button>
                <span class="stat-icon"><X /></span
                ><span
                  ><small>Taxa de cancelamento</small
                  ><strong>{{ reportSummary ? `${cancellationRate}%` : '—' }}</strong></span
                >
              </button>
            </div>
            <section class="management-panel">
              <h2>Utilização por espaço</h2>
              <p>Reservas que ocupam o espaço no período padrão da API.</p>
              <div v-for="s in reportUsage" :key="s.id" class="usage-row">
                <span>{{ s.name }}</span>
                <div class="usage-track">
                  <i :style="{ width: percentage(s.total, reportUsage) }"></i>
                </div>
                <strong>{{ s.total }}</strong>
              </div>
            </section>
            <p class="help">Os totais de reservas seguem todos os filtros e independem da paginação. A utilização por espaço considera as reservas que ocupam horário (pendentes, confirmadas e em andamento); o filtro de status altera apenas os totais de reservas. O detalhamento por horário ainda não é fornecido pela API.</p>
          </template>
          <Admin
            v-if="page === 'admin' && profile === 'Gestor' && !previewMode"
            :current-user-id="userId"
          />
          <section v-if="previewMode && ['admin', 'history'].includes(page)" class="management-panel"><h2>{{ page === 'admin' ? 'Administração' : 'Histórico de acessos' }}</h2><p>Esta área exibe informações protegidas que só podem ser consultadas pela API após autenticação.</p></section>
          <History v-if="page === 'history' && profile === 'Gestor' && !previewMode" />
          <footer class="content-footer">
            <span>CRESENDO</span
            ><span>Espaços organizados para um cuidado melhor.</span>
          </footer>
        </main>
      </div>
    </template>
  </div>
</template>
