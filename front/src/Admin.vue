<script setup>
import { ref, reactive, watch, onMounted, onUnmounted } from "vue";
import * as api from "./api";

const props = defineProps(["currentUserId"]);

const PROFILE_OPTIONS = [
  { slug: "voluntario", label: "Voluntário" },
  { slug: "responsavel", label: "Responsável pelo Espaço" },
];
const PROFILE_LABEL = {
  voluntario: "Voluntário",
  responsavel: "Responsável pelo Espaço",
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
  password: "",
  profiles: ["voluntario"],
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
      password: form.password,
      profiles: [...form.profiles],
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
  const payload = { profiles: [...d.profiles], is_active: d.is_active };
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
</script>
<template>
  <div>
    <div class="page-heading">
      <div>
        <span class="eyebrow">ADMINISTRAÇÃO</span>
        <h1>Usuários e acessos<span class="green">.</span></h1>
        <p>
          Cadastre voluntários e responsáveis e controle quem pode entrar no
          sistema.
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
            <option value="voluntario">Voluntário</option>
            <option value="responsavel">Responsável pelo Espaço</option>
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
              {{ u.email }}<span v-if="u.cpf"> · CPF {{ u.cpf }}</span>
            </p>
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
          </div>
        </div>

        <form
          v-if="draft && draft.id === u.id"
          class="management-panel settings"
          @submit.prevent="saveEdit"
        >
          <h3>Editar {{ u.name }}</h3>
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