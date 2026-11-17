export const spaces = [
  {
    id: 1,
    name: "Sala 101",
    category: "Salas",
    capacity: 30,
    floor: "Bloco A · Térreo",
    equipment: ["Projetor", "Ar-condicionado", "Wi-Fi"],
    image:
      "https://images.unsplash.com/photo-1509062522246-3755977927d7?auto=format&fit=crop&w=900&q=85",
    description:
      "Um ambiente para compartilhar conhecimento. Ideal para aulas, encontros e reuniões de estudos.",
  },
  {
    id: 2,
    name: "Sala 102",
    category: "Salas",
    capacity: 20,
    floor: "Bloco A · 1º andar",
    equipment: ["TV", "Ar-condicionado", "Wi-Fi"],
    image:
      "https://images.unsplash.com/photo-1497366754035-f200968a6e72?auto=format&fit=crop&w=900&q=85",
    description:
      "Espaço acolhedor para reuniões de equipe e atividades em pequenos grupos.",
  },
  {
    id: 3,
    name: "Auditório",
    category: "Auditórios",
    capacity: 200,
    floor: "Bloco B · Térreo",
    equipment: ["Projetor", "Som ambiente", "Ar-condicionado"],
    image:
      "https://images.unsplash.com/photo-1511578314322-379afb476865?auto=format&fit=crop&w=900&q=85",
    description:
      "Estrutura para palestras, apresentações e grandes encontros da comunidade.",
  },
  {
    id: 4,
    name: "Quadra poliesportiva",
    category: "Quadras",
    capacity: 60,
    floor: "Área externa",
    equipment: ["Iluminação", "Vestiário"],
    image:
      "https://images.unsplash.com/photo-1546519638-68e109498ffc?auto=format&fit=crop&w=900&q=85",
    description:
      "Esporte e convivência em um espaço dedicado às atividades coletivas.",
  },
  {
    id: 5,
    name: "Laboratório de informática",
    category: "Laboratórios",
    capacity: 25,
    floor: "Bloco C · 1º andar",
    equipment: ["Computadores", "Projetor", "Ar-condicionado"],
    image:
      "https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=900&q=85",
    description:
      "Tecnologia a serviço da aprendizagem, com estações de trabalho para atividades práticas.",
  },
];

export const initialReservations = [
  {
    id: 1,
    space: 1,
    date: "2026-11-10",
    slot: 1,
    owner: "Ana Souza",
    activity: "Oficina de leitura",
    status: "Confirmada",
  },
  {
    id: 2,
    space: 2,
    date: "2026-11-10",
    slot: 2,
    owner: "Pedro Lima",
    activity: "Reunião de voluntários",
    status: "Pendente",
  },
  {
    id: 3,
    space: 1,
    date: "2026-11-11",
    slot: 3,
    owner: "Mariana Costa",
    activity: "Reforço escolar",
    status: "Pendente",
  },
  {
    id: 4,
    space: 3,
    date: "2026-11-12",
    slot: 1,
    owner: "Carlos Santos",
    activity: "Encontro da comunidade",
    status: "Confirmada",
  },
  {
    id: 5,
    space: 4,
    date: "2026-11-09",
    slot: 4,
    owner: "Ana Souza",
    activity: "Treino de futsal",
    status: "Cancelada",
  },
];

export const initialUsers = [
  {
    id: 1,
    name: "Ana Souza",
    email: "ana@sesfa.org.br",
    password: "ana1234",
    role: "Voluntário",
  },
  {
    id: 2,
    name: "Pedro Lima",
    email: "pedro@sesfa.org.br",
    password: "pedro1234",
    role: "Responsável pelo Espaço",
  },
  {
    id: 3,
    name: "Carlos Santos",
    email: "carlos@sesfa.org.br",
    password: "carlos1234",
    role: "Gestor",
  },
];
