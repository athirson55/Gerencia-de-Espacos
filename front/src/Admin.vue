<script setup>
import { ref, reactive, watch, onMounted, onUnmounted } from "vue";
import * as api from "./api";

const props = defineProps(["currentUserId"]);

const PROFILE_OPTIONS = [
  { slug: "voluntario", label: "Profissional" },
  { slug: "responsavel", label: "Responsável pelo Espaço" },
  { slug: "funcionario", label: "Funcionário autorizado" },
];
const PERMISSION_OPTIONS = [
  ["dashboard.view", "Dashboard administrativo"],
  ["spaces.view", "Consultar salas"],
  ["spaces.manage", "Cadastrar e configurar salas"],
  ["bookings.view", "Consultar reservas"],
  ["bookings.people.view", "Consultar nomes e contatos de solicitantes"],
  ["bookings.create", "Solicitar locações"],
  ["bookings.review", "Aprovar ou recusar solicitações"],
  ["bookings.cancel", "Cancelar locações"],
  ["reports.view", "Consultar relatórios administrativos"],
];
const PROFILE_LABEL = {
  voluntario: "Profissional",
  responsavel: "Responsável pelo Espaço",
  funcionario: "Funcionário autorizado",
  gestor: "Gestor",
};

// ---- lista de usuários
const users = ref([]);
const meta = ref({ current_page: 1, last_page: 1, total: 0 });
const filters = reactive({ search: "", profile: "", status: "" });
const listError = ref("");
let requestId = 0;

async function load(page = 1) {
  const current = ++requestId;
  try {
    const response = await api.users({
      search: filters.search.trim(),
      profile: filters.profile,
      status: filters.status,
      per_page: 20,
      page,
    });
    if (current !== requestId) return; // chegou uma busca mais nova
    users.value = response.data;
    meta.value = response.meta;
    listError.value = "";
  } catch (e) {
    if (current === requestId) listError.value = api.errorMessage(e);
  }
}

let timer = null;
watch(filters, () => {
  clearTimeout(timer);
  timer = setTimeout(() => load(1), 300);
});
onMounted(() => load(1));
onUnmounted(() => clearTimeout(timer));

// ---- novo usuário
const emptyForm = () => ({
  name: "",
  email: "",
  cpf: "",
  phone: "",
  specialty: "",
  professional_registration: "",
  password: "",
  profiles: ["voluntario"],
  permissions: [],
});
const form = reactive(emptyForm());
const formError = ref("");
const formOk = ref("");
const saving = ref(false);

async function createUser() {
  formError.value = "";
  formOk.value = "";
  if (!form.profiles.length) {
    formError.value = "Escolha pelo menos um perfil.";
    return;
  }
  saving.value = true;
  try {
    const response = await api.createUser({
      name: form.name.trim(),
      email: form.email.trim(),
      cpf: form.cpf.trim() || null,
      phone: form.phone.trim() || null,
      specialty: form.specialty.trim() || null,
      professional_registration: form.professional_registration.trim() || null,
      password: form.password,
      profiles: [...form.profiles],
      permissions: form.profiles.includes("funcionario") ? [...form.permissions] : [],
    });
    formOk.value = `Usuário ${response.data.name} cadastrado.`;
    Object.assign(form, emptyForm());
    await load(1);
  } catch (e) {
    formError.value = api.errorMessage(e);
  } finally {
    saving.value = false;
  }
}

// ---- edição de um usuário
const draft = ref(null);
const editError = ref("");
const editOk = ref("");

function startEdit(user) {
  editError.value = "";
  editOk.value = "";
  draft.value = {
    id: user.id,
    profiles: user.profiles.filter((p) => p !== "gestor"),
    is_active: user.is_active,
    phone: user.phone || "",
    specialty: user.specialty || "",
    professional_registration: user.professional_registration || "",
    permissions: [...(user.permissions || [])],
    password: "",
  };
}
function cancelEdit() {
  draft.value = null;
}

async function saveEdit() {
  editError.value = "";
  editOk.value = "";
  const d = draft.value;
  if (!d.profiles.length) {
    editError.value = "Escolha pelo menos um perfil.";
    return;
  }
  const payload = {
    profiles: [...d.profiles], is_active: d.is_active,
    phone: d.phone.trim() || null,
    specialty: d.specialty.trim() || null,
    professional_registration: d.professional_registration.trim() || null,
    permissions: d.profiles.includes("funcionario") ? [...d.permissions] : [],
  };
  if (d.password) payload.password = d.password;
  try {
    const response = await api.updateUser(d.id, payload);
    users.value = users.value.map((u) => (u.id === d.id ? response.data : u));
    editOk.value = `Dados de ${response.data.name} atualizados.`;
    draft.value = null;
  } catch (e) {
    editError.value = api.errorMessage(e);
  }
}

const historyUserId = ref(null);
const historyRows = ref([]);
const historyMeta = ref(null);
const historyError = ref("");
const historyFilters = reactive({ from: "", to: "", status: "" });
async function loadHistory(user, page = 1) {
  historyUserId.value = user.id;
  historyError.value = "";
  try {
    const response = await api.professionalBookings(user.id, { ...historyFilters, per_page: 20, page });
    historyRows.value = response.data;
    historyMeta.value = response.meta;
  } catch (error) {
    historyError.value = api.errorMessage(error);
  }
}
</script>
<template>
  <div>
    <div class="page-heading">
      <div>
        <span class="eyebrow">ADMINISTRAÇÃO</span>
        <h1>Usuários e acessos<span class="green">.</span></h1>
        <p>
          Cadastre profissionais e funcionários autorizados, mantenha os dados administrativos e controle os acessos.
        </p>
      </div>
    </div>

    <form class="management-panel settings" @submit.prevent="createUser">
      <h2>Novo usuário</h2>
      <label>
        Nome completo
        <input
          v-model="form.name"
          required
          maxlength="255"
          autocomplete="off"
        />
      </label>
      <label>
        E-mail
        <input
          type="email"
          v-model="form.email"
          required
          maxlength="255"
          autocomplete="off"
        />
      </label>
      <label>
        CPF (opcional)
        <input
          v-model="form.cpf"
          inputmode="numeric"
          maxlength="14"
          placeholder="000.000.000-00"
          autocomplete="off"
        />
      </label>
      <label>Telefone de contato <input v-model="form.phone" maxlength="20" autocomplete="tel" /></label>
      <template v-if="form.profiles.includes('voluntario')">
        <label>Especialidade <input v-model="form.specialty" maxlength="120" /></label>
        <label>Registro profissional (quando aplicável) <input v-model="form.professional_registration" maxlength="80" placeholder="Ex.: CRP e número" /></label>
      </template>
      <label>
        Senha inicial
        <input
          type="password"
          v-model="form.password"
          required
          minlength="8"
          maxlength="72"
          placeholder="No mínimo 8 caracteres"
          autocomplete="new-password"
        />
      </label>
      <label
        v-for="option in PROFILE_OPTIONS"
        :key="option.slug"
        class="checkbox"
      >
        <input type="checkbox" :value="option.slug" v-model="form.profiles" />
        {{ option.label }}
      </label>
      <fieldset v-if="form.profiles.includes('funcionario')" class="permission-fieldset">
        <legend>Permissões liberadas</legend>
        <label v-for="[permission, label] in PERMISSION_OPTIONS" :key="permission" class="checkbox">
          <input type="checkbox" :value="permission" v-model="form.permissions" />{{ label }}
        </label>
      </fieldset>
      <p class="help">
        O perfil de Gestor só pode ser concedido diretamente no banco de dados.
      </p>
      <button class="primary" :disabled="saving">Cadastrar usuário</button>
      <p v-if="formError" class="error" role="alert">{{ formError }}</p>
      <p v-if="formOk" class="feedback" role="status">{{ formOk }}</p>
    </form>

    <section class="management-panel">
      <h2>Usuários cadastrados ({{ meta.total }})</h2>
      <div class="filters">
        <div class="search">
          <input
            v-model="filters.search"
            aria-label="Buscar usuário"
            placeholder="Buscar por nome ou e-mail..."
          />
        </div>
        <label>
          <select v-model="filters.profile" aria-label="Filtrar por perfil">
            <option value="">Todos os perfis</option>
            <option value="voluntario">Profissional</option>
            <option value="responsavel">Responsável pelo Espaço</option>
            <option value="funcionario">Funcionário autorizado</option>
            <option value="gestor">Gestor</option>
          </select>
        </label>
        <label>
          <select v-model="filters.status" aria-label="Filtrar por situação">
            <option value="">Todas as situações</option>
            <option value="ativos">Ativos</option>
            <option value="inativos">Inativos</option>
          </select>
        </label>
      </div>
      <p v-if="listError" class="error" role="alert">{{ listError }}</p>
      <p v-if="editOk" class="feedback" role="status">{{ editOk }}</p>

      <div v-for="u in users" :key="u.id">
        <div class="request-row">
          <div>
            <h3>{{ u.name }}</h3>
            <p>
              {{ u.email }}<span v-if="u.phone"> · {{ u.phone }}</span><span v-if="u.professional_registration"> · {{ u.professional_registration }}</span>
            </p>
            <small v-if="u.specialty">{{ u.specialty }} · </small><small>{{ u.booking_count }} locações<span v-if="u.last_booking_date"> · última em {{ u.last_booking_date }}</span></small><br />
            <small>{{
              u.profiles.map((p) => PROFILE_LABEL[p]).join(" · ") ||
              "Sem perfil"
            }}</small>
          </div>
          <div class="row-actions">
            <span
              class="reservation-status"
              :class="u.is_active ? 'Confirmada' : 'Cancelada'"
              >{{ u.is_active ? "Ativo" : "Inativo" }}</span
            >
            <button class="secondary" @click="startEdit(u)">Editar</button>
            <button v-if="u.profiles.includes('voluntario')" class="secondary" @click="loadHistory(u)">Histórico de locações</button>
          </div>
        </div>

        <form
          v-if="draft && draft.id === u.id"
          class="management-panel settings"
          @submit.prevent="saveEdit"
        >
          <h3>Editar {{ u.name }}</h3>
          <label>Telefone <input v-model="draft.phone" maxlength="20" /></label>
          <template v-if="draft.profiles.includes('voluntario')">
            <label>Especialidade <input v-model="draft.specialty" maxlength="120" /></label>
            <label>Registro profissional <input v-model="draft.professional_registration" maxlength="80" /></label>
          </template>
          <label
            v-for="option in PROFILE_OPTIONS"
            :key="option.slug"
            class="checkbox"
          >
            <input
              type="checkbox"
              :value="option.slug"
              v-model="draft.profiles"
            />
            {{ option.label }}
          </label>
          <fieldset v-if="draft.profiles.includes('funcionario')" class="permission-fieldset">
            <legend>Permissões liberadas</legend>
            <label v-for="[permission, label] in PERMISSION_OPTIONS" :key="permission" class="checkbox">
              <input type="checkbox" :value="permission" v-model="draft.permissions" />{{ label }}
            </label>
          </fieldset>
          <label class="checkbox">
            <input
              type="checkbox"
              v-model="draft.is_active"
              :disabled="u.id === currentUserId"
            />
            Conta ativa
          </label>
          <label>
            Nova senha (deixe em branco para manter)
            <input
              type="password"
              v-model="draft.password"
              minlength="8"
              maxlength="72"
              autocomplete="new-password"
            />
          </label>
          <p v-if="editError" class="error" role="alert">{{ editError }}</p>
          <button class="primary">Salvar alterações</button>
          <button type="button" class="secondary" @click="cancelEdit">
            Cancelar
          </button>
        </form>
        <section v-if="historyUserId === u.id" class="management-panel professional-history">
          <div class="section-title"><h3>Histórico de locações de {{ u.name }}</h3><button class="text-button" @click="historyUserId = null">Fechar</button></div>
          <div class="filters">
            <label>De <input type="date" v-model="historyFilters.from" /></label>
            <label>AtÃ© <input type="date" v-model="historyFilters.to" :min="historyFilters.from" /></label>
            <label>Status <select v-model="historyFilters.status"><option value="">Todos</option><option value="pendente">Pendente</option><option value="confirmada">Confirmada</option><option value="em_andamento">Em andamento</option><option value="recusada">Recusada</option><option value="cancelada">Cancelada</option></select></label>
            <button class="secondary" @click="loadHistory(u)">Aplicar filtros</button>
          </div>
          <p v-if="historyError" class="error" role="alert">{{ historyError }}</p>
          <div v-for="booking in historyRows" :key="booking.id" class="request-row">
            <strong>{{ booking.space }}</strong><span>{{ booking.date }} · {{ booking.start_time }}–{{ booking.end_time }}</span><span>{{ booking.status }}</span>
          </div>
          <div v-if="historyMeta && historyMeta.last_page > 1" class="agenda-controls">
            <button class="secondary" :disabled="historyMeta.current_page <= 1" @click="loadHistory(u, historyMeta.current_page - 1)">Anterior</button><strong>Página {{ historyMeta.current_page }} de {{ historyMeta.last_page }}</strong><button class="secondary" :disabled="historyMeta.current_page >= historyMeta.last_page" @click="loadHistory(u, historyMeta.current_page + 1)">Próxima</button>
          </div>
        </section>
      </div>

      <div v-if="!users.length" class="empty">
        <h2>Nenhum usuário encontrado</h2>
        <p>Ajuste a busca ou os filtros.</p>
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
