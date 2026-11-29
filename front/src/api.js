const BASE_URL = import.meta.env?.VITE_API_URL ?? "http://127.0.0.1:8000/api";
const TOKEN_KEY = "sesfa_token";

export const getToken = () => sessionStorage.getItem(TOKEN_KEY);
export const setToken = (token) =>
  token
    ? sessionStorage.setItem(TOKEN_KEY, token)
    : sessionStorage.removeItem(TOKEN_KEY);

export class ApiError extends Error {
  constructor(status, body, message) {
    super(body?.message ?? message ?? "Erro na requisição");
    this.status = status; // 0 = não conseguiu falar com o servidor
    this.errors = body?.errors ?? {}; // erros por campo (422)
    this.body = body; // no 409 traz body.conflicts
  }
}

/** Texto pronto para mostrar ao usuário. */
export function errorMessage(e) {
  if (e instanceof ApiError) {
    const first = Object.values(e.errors ?? {}).flat()[0];
    return first ?? e.message;
  }
  return "Não foi possível concluir a operação. Tente novamente.";
}

const queryString = (params = {}) => {
  const entries = Object.entries(params).filter(
    ([, v]) => v !== undefined && v !== null && v !== "",
  );
  return entries.length ? "?" + new URLSearchParams(entries) : "";
};

async function request(method, path, { params, body } = {}) {
  const headers = { Accept: "application/json" };
  if (body !== undefined) headers["Content-Type"] = "application/json";
  if (getToken()) headers.Authorization = `Bearer ${getToken()}`;

  let response;
  try {
    response = await fetch(BASE_URL + path + queryString(params), {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
  } catch {
    throw new ApiError(
      0,
      null,
      "Não foi possível conectar ao servidor. Confira se a API está rodando.",
    );
  }

  const data = await response.json().catch(() => null);

  if (!response.ok) {
    // Token inválido ou expirado fora do login: limpa a sessão
    if (response.status === 401 && path !== "/auth/login") setToken(null);
    throw new ApiError(response.status, data);
  }

  return data;
}

const get = (path, params) => request("GET", path, { params });
const post = (path, body = {}) => request("POST", path, { body });
const patch = (path, body = {}) => request("PATCH", path, { body });
const del = (path) => request("DELETE", path);

// ---------- Autenticação ----------
// Vários perfis: a resposta traz requires_profile_selection: true e "profiles".
export async function login(loginValue, password) {
  const data = await post("/auth/login", { login: loginValue, password });
  setToken(data.token); // token final, ou temporário (só serve para escolher o perfil)
  return data;
}
export async function selectProfile(profile) {
  const data = await post("/auth/select-profile", { profile });
  setToken(data.token);
  return data;
}
export const me = () => get("/auth/me");
export async function logout() {
  try {
    await post("/auth/logout");
  } catch {
    /* sem rede ou token já inválido: segue com a saída local */
  } finally {
    setToken(null);
  }
}

// ---------- Espaços ----------
export const spaces = (params) => get("/espacos", params);
export const space = (id) => get(`/espacos/${id}`);
export const availability = (id, date) =>
  get(`/espacos/${id}/disponibilidade`, { data: date }); // YYYY-MM-DD
export const nextAvailability = (id) => get(`/espacos/${id}/proxima-disponibilidade`);
export const createSpace = (payload) => post("/espacos", payload);
export const updateSpace = (id, payload) => patch(`/espacos/${id}`, payload);

// ---------- Reservas ----------
export const createBooking = (payload) => post("/reservas", payload);
export const myBookings = (params) => get("/minhas-reservas", params); // status: ativas | historico
export const updateBooking = (id, payload) => patch(`/reservas/${id}`, payload);
export const cancelBooking = (id) => del(`/reservas/${id}`);
export const approveBooking = (id) => patch(`/reservas/${id}/aprovar`);
export const rejectBooking = (id) => patch(`/reservas/${id}/recusar`);
export const recentBookings = (params) => get("/reservas/recentes", params); // painel web

// ---------- Dashboard ----------
export const dashboardMetrics = (params) => get("/dashboard/metricas", params);
export const dashboardRealtime = () => get("/dashboard/agora");
export const dashboardRooms = (params) => get("/dashboard/salas", params);
export const roomManagement = (id, params) => get(`/espacos/${id}/gestao`, params);

// ---------- Notificações ----------
export const notifications = (params) => get("/notificacoes", params);
export const markNotificationRead = (id) => patch(`/notificacoes/${id}/lida`);
export const markAllNotificationsRead = () =>
  post("/notificacoes/marcar-todas-lidas");

// ---------- Relatórios ----------
export const reportPreview = (type, params) => get(`/relatorios/${type}`, params);

// O download precisa do token no cabeçalho, então não dá para usar um link simples
export async function downloadReport(type, params) {
  let response;
  try {
    response = await fetch(
      `${BASE_URL}/relatorios/${type}/exportar${queryString(params)}`,
      { headers: { Authorization: `Bearer ${getToken()}`, Accept: "text/csv" } },
    );
  } catch {
    throw new ApiError(0, null, "Não foi possível conectar ao servidor.");
  }
  if (!response.ok)
    throw new ApiError(response.status, await response.json().catch(() => null));

  const filename =
    /filename="?([^";]+)"?/.exec(
      response.headers.get("Content-Disposition") ?? "",
    )?.[1] ?? `relatorio-${type}.csv`;

  const link = document.createElement("a");
  link.href = URL.createObjectURL(await response.blob());
  link.download = filename;
  link.click();
  URL.revokeObjectURL(link.href);
}

// ---------- LGPD ----------
export const myData = () => get("/lgpd/meus-dados");
export const anonymizeAccount = (password) =>
  post("/lgpd/anonimizar", { password });

// ---------- Recursos / equipamentos ----------
export const amenities = () => get("/recursos"); // [{ id, name, icon }]

// ---------- Usuários (só o gestor) ----------
export const users = (params) => get("/usuarios", params);
export const createUser = (payload) => post("/usuarios", payload);
export const updateUser = (id, payload) => patch(`/usuarios/${id}`, payload);
export const professionalBookings = (id, params) => get(`/usuarios/${id}/locacoes`, params);

// ---------- Auditoria (só o gestor) ----------
// params: action, user_id, from, to (YYYY-MM-DD), per_page, page
export const auditLog = (params) => get("/auditoria", params);
