// Converte o que a API devolve para o formato que as telas já usam.

import nestRoom from "./assets/sala-ninho.svg";
import flourishRoom from "./assets/sala-florecer.svg";
import auroraRoom from "./assets/sala-aurora.svg";
import genericRoom from "./assets/ambiente-default.svg";

export const PROFILE_LABEL = {
  voluntario: "Profissional",
  responsavel: "Responsável pelo Espaço",
  funcionario: "Funcionário autorizado",
  gestor: "Gestor",
};

const CATEGORY_LABEL = {
  sala_de_aula: "Salas",
  auditorio: "Auditórios",
  laboratorio: "Laboratórios",
  quadra: "Quadras",
  outros: "Outros",
};

// Imagem usada enquanto o espaço não tem foto cadastrada (photo_url vem vazio)
const ROOM_IDENTITY = {
  "Sala Ninho": { key: "ninho", color: "#9274B4", image: nestRoom },
  "Sala Florecer": { key: "florecer", color: "#B7D2C5", image: flourishRoom },
  "Sala Aurora": { key: "aurora", color: "#EAC66F", image: auroraRoom },
};

const STATUS_LABEL = {
  pendente: "Pendente",
  confirmada: "Confirmada",
  em_andamento: "Em andamento",
  recusada: "Recusada",
  cancelada: "Cancelada",
};

const hhmm = (t) => String(t ?? "").slice(0, 5);
const minutes = (t) => {
  const [h, m] = hhmm(t).split(":").map(Number);
  return h * 60 + (m || 0);
};

export function toSpace(s) {
  const identity = ROOM_IDENTITY[s.name] ?? { key: "ambiente", color: "#9274B4", image: genericRoom };
  const configured = [s.capacity, s.location, s.responsible?.id, s.opens_at, s.closes_at,
    s.available_days, s.min_advance_days, s.max_duration_hours, s.requires_approval]
    .every((value) => value !== null && value !== undefined);
  return {
    id: s.id,
    name: s.name,
    category: CATEGORY_LABEL[s.category] ?? "Outros",
    capacity: s.capacity,
    floor: s.location ?? "LocalizaÃ§Ã£o a configurar",
    equipment: (s.amenities ?? []).map((a) => a.name),
    image: s.photo_url ?? identity.image,
    theme: identity.key,
    color: identity.color,
    configured,
    active: s.is_active,
    nextAvailable: null,
    nextAvailabilityChecked: false,
    nextAvailabilityError: false,
    description: s.description ?? "",
    rules: s.rules ?? [],
    responsibleId: s.responsible?.id ?? null,
    requiresApproval: s.requires_approval,
    opensAt: s.opens_at,
    closesAt: s.closes_at,
    minAdvanceDays: s.min_advance_days,
    maxDurationHours: s.max_duration_hours,
  };
}

// As telas trabalham com blocos de 2h a partir das 08h (slot 0 = 08–10h).
// startTime/endTime guardam o horário exato vindo da API.
export function toRecord(b, fallbackOwner = "") {
  const start = hhmm(b.start_time);
  const end = hhmm(b.end_time);

  return {
    id: b.id,
    space: b.space?.id ?? b.space_id,
    date: b.date,
    slot: Math.floor((minutes(start) - 480) / 120),
    endSlot: Math.ceil((minutes(end) - 480) / 120),
    startTime: start,
    endTime: end,
    owner: b.user?.name ?? fallbackOwner,
    activity: b.activity,
    attendees: b.attendees ?? null,
    notes: b.notes ?? "",
    status: STATUS_LABEL[b.status] ?? b.status,
  };
}

// Aviso do servidor -> formato da tela de notificações
export function toNotification(n) {
  return {
    id: n.id,
    type: n.type,
    title: n.title,
    text: n.message,
    read: n.read,
    createdAt: n.created_at,
  };
}
