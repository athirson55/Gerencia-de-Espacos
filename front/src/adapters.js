// Converte o que a API devolve para o formato que as telas já usam.

export const PROFILE_LABEL = {
  voluntario: "Voluntário",
  responsavel: "Responsável pelo Espaço",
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
const unsplash = (id) =>
  `https://images.unsplash.com/${id}?auto=format&fit=crop&w=900&q=85`;
const CATEGORY_IMAGE = {
  sala_de_aula: unsplash("photo-1509062522246-3755977927d7"),
  auditorio: unsplash("photo-1511578314322-379afb476865"),
  laboratorio: unsplash("photo-1516321318423-f06f85e504b3"),
  quadra: unsplash("photo-1546519638-68e109498ffc"),
  outros: unsplash("photo-1497366754035-f200968a6e72"),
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
  return {
    id: s.id,
    name: s.name,
    category: CATEGORY_LABEL[s.category] ?? "Outros",
    capacity: s.capacity,
    floor: s.location,
    equipment: (s.amenities ?? []).map((a) => a.name),
    image: s.photo_url ?? CATEGORY_IMAGE[s.category] ?? CATEGORY_IMAGE.outros,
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