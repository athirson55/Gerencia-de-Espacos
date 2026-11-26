<script setup>
import { ref, reactive } from "vue";
import * as api from "./api";

const dialog = ref(null);
const form = reactive({ current: "", next: "", confirm: "" });
const error = ref("");
const done = ref(false);
const saving = ref(false);

function reset() {
  form.current = form.next = form.confirm = "";
  error.value = "";
  done.value = false;
}

function open() {
  reset();
  dialog.value.showModal();
}

function close() {
  dialog.value.close();
  reset(); // não deixa as senhas digitadas na memória do componente
}

async function submit() {
  error.value = "";

  if (form.next !== form.confirm) {
    error.value = "A confirmação não confere com a nova senha.";
    return;
  }

  saving.value = true;
  try {
    await api.changePassword({
      current_password: form.current,
      password: form.next,
      password_confirmation: form.confirm,
    });
    form.current = form.next = form.confirm = "";
    done.value = true;
  } catch (e) {
    error.value = api.errorMessage(e);
  } finally {
    saving.value = false;
  }
}

defineExpose({ open });
</script>

<template>
  <dialog ref="dialog" aria-labelledby="password-title" @cancel.prevent="close">
    <h2 id="password-title">Alterar minha senha</h2>

    <template v-if="done">
      <p role="status">
        Senha alterada. Suas outras sessões foram encerradas por segurança.
      </p>
      <button class="primary" @click="close">Fechar</button>
    </template>

    <form v-else class="settings" @submit.prevent="submit">
      <label>
        Senha atual
        <input
          type="password"
          v-model="form.current"
          autocomplete="current-password"
          required
        />
      </label>
      <label>
        Nova senha
        <input
          type="password"
          v-model="form.next"
          minlength="8"
          maxlength="72"
          autocomplete="new-password"
          required
        />
      </label>
      <label>
        Confirmar nova senha
        <input
          type="password"
          v-model="form.confirm"
          minlength="8"
          maxlength="72"
          autocomplete="new-password"
          required
        />
      </label>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <button class="primary" :disabled="saving">
        {{ saving ? "Salvando..." : "Salvar nova senha" }}
      </button>
      <button type="button" class="secondary" @click="close">Cancelar</button>
    </form>
  </dialog>
</template>
