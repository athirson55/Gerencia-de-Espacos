<script setup>
import { ref, reactive, watch, onMounted, onUnmounted } from "vue";
import { Clock3 } from "lucide-vue-next";
import * as api from "./api";

const ACTIONS = [
  { value: "", label: "Todas as ações" },
  { value: "booking.create", label: "Reserva solicitada" },
  { value: "booking.update", label: "Reserva alterada" },
  { value: "booking.cancel", label: "Reserva cancelada" },
  { value: "booking.approve", label: "Reserva aprovada" },
  { value: "booking.reject", label: "Reserva recusada" },
  { value: "user.create", label: "Usuário cadastrado" },
  { value: "user.update", label: "Usuário alterado" },
  { value: "report.export", label: "Relatório exportado" },
  { value: "lgpd.export", label: "Dados pessoais exportados" },
  { value: "lgpd.anonymize", label: "Dados pessoais anonimizados" },
];

const PROFILE_LABEL = {
  voluntario: "Voluntário",
  responsavel: "Responsável pelo Espaço",
  gestor: "Gestor",
};

const events = ref([]);
const meta = ref({ current_page: 1, last_page: 1, total: 0 });
const filters = reactive({ action: "", from: "", to: "" });
const error = ref("");
const loading = ref(false);
let requestId = 0;

async function load(page = 1) {
  const current = ++requestId;
  loading.value = true;
  try {
    const response = await api.auditLog({
      action: filters.action,
      from: filters.from,
      to: filters.to,
      per_page: 20,
      page,
    });
    if (current !== requestId) return; // chegou uma busca mais nova
    events.value = response.data;
    meta.value = response.meta;
    error.value = "";
  } catch (e) {
    if (current === requestId) error.value = api.errorMessage(e);
  } finally {
    if (current === requestId) loading.value = false;
  }
}

const formatDateTime = (iso) =>
  iso ? new Date(iso).toLocaleString("pt-BR") : "";

const formatDate = (iso) => iso?.split("-").reverse().join("/");

/** Resumo curto do que foi afetado, só com o que o registro guarda (sem dados pessoais). */
function summary(event) {
  const d = event.details;
  if (!d) return "";

  if (event.action.startsWith("booking.")) {
    const parts = [d.space ?? (d.space_id ? `Espaço ${d.space_id}` : "")];
    if (d.date) {
      parts.push(`${formatDate(d.date)} · ${d.start_time}–${d.end_time}`);
    }
    return parts.filter(Boolean).join(" · ");
  }

  if (event.action === "report.export") {
    return `${d.type === "ocupacao" ? "Ocupação" : "Reservas"} · ${formatDate(d.from)} a ${formatDate(d.to)}`;
  }

  if (event.action === "user.create" || event.action === "user.update") {
    return d.user_id ? `Usuário ${d.user_id}` : "";
  }

  return "";
}

let timer = null;
watch(filters, () => {
  clearTimeout(timer);
  timer = setTimeout(() => load(1), 250);
});

onMounted(() => load(1));
onUnmounted(() => clearTimeout(timer));
</script>

<template>
  <div>
    <div class="page-heading">
      <div>
        <span class="eyebrow">RASTREABILIDADE</span>
        <h1>Histórico de alterações<span class="green">.</span></h1>
        <p>Acompanhe quem realizou cada ação e quando.</p>
      </div>
    </div>

    <section class="management-panel">
      <div class="filters">
        <label>
          <select v-model="filters.action" aria-label="Filtrar por ação">
            <option v-for="a in ACTIONS" :key="a.value" :value="a.value">
              {{ a.label }}
            </option>
          </select>
        </label>
        <label>
          De
          <input type="date" v-model="filters.from" aria-label="Data inicial" />
        </label>
        <label>
          Até
          <input type="date" v-model="filters.to" aria-label="Data final" />
        </label>
      </div>

      <p v-if="error" class="error" role="alert">{{ error }}</p>

      <div v-for="event in events" :key="event.id" class="request-row">
        <div>
          <h3>{{ event.label }}</h3>
          <p>
            {{ event.actor?.name ?? "Usuário removido" }}
            <span v-if="event.profile">
              ({{ PROFILE_LABEL[event.profile] ?? event.profile }})</span
            >
            · {{ formatDateTime(event.created_at) }}
          </p>
          <small v-if="summary(event)">{{ summary(event) }}</small>
        </div>
        <Clock3 size="18" />
      </div>

      <div v-if="!events.length && !loading && !error" class="empty">
        <Clock3 />
        <h2>Nenhuma alteração registrada</h2>
        <p>As ações nas reservas e configurações aparecerão aqui.</p>
      </div>

      <div v-if="meta.last_page > 1" class="agenda-controls">
        <button
          class="secondary"
          :disabled="meta.current_page <= 1"
          @click="load(meta.current_page - 1)"
        >
          ← Anterior</button
        ><strong>Página {{ meta.current_page }} de {{ meta.last_page }}</strong
        ><button
          class="secondary"
          :disabled="meta.current_page >= meta.last_page"
          @click="load(meta.current_page + 1)"
        >
          Próxima →
        </button>
      </div>
    </section>
  </div>
</template>
