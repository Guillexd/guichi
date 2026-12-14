<script setup>
import { ref } from "vue";
import { Printer, Send } from "lucide-vue-next";
import { useWorkspace } from "../../shared/context";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
const props = defineProps({ visit: Number });
const emit = defineEmits(["close"]);
const { repos, busy, run } = useWorkspace();
const format = ref("80mm"),
    channel = ref("email"),
    recipient = ref(""),
    sent = ref(false);
async function send() {
    sent.value = !!(await run(
        () =>
            repos.receipts.send(props.visit, {
                format: format.value,
                channel: channel.value,
                recipient: recipient.value,
            }),
        "Solicitud de envío en cola",
    ));
}
</script>
<template>
    <Modal
        title="Nota de venta"
        :eyebrow="`Cuenta #${visit} · Pagada`"
        @close="emit('close')"
        ><label
            >Tamaño de papel<select v-model="format">
                <option
                    v-for="[value, label] in [
                        ['58mm', 'Rollo de 58 mm'],
                        ['80mm', 'Rollo de 80 mm'],
                        ['A6', 'A6'],
                        ['A5', 'A5'],
                        ['A4', 'A4'],
                        ['letter', 'Carta'],
                    ]"
                    :value="value"
                >
                    {{ label }}
                </option>
            </select></label
        ><Button
            as="a"
            :href="repos.receipts.url(visit, format)"
            target="_blank"
            rel="noopener"
            ><Printer />Abrir PDF para imprimir</Button
        >
        <h3 class="subheading">Enviar al cliente</h3>
        <form @submit.prevent="send">
            <label
                >Canal<select
                    v-model="channel"
                    @change="
                        recipient = '';
                        sent = false;
                    "
                >
                    <option value="email">Correo (PDF adjunto)</option>
                    <option value="whatsapp">
                        WhatsApp (enlace válido 24 h)
                    </option>
                </select></label
            ><label
                >{{
                    channel === "email"
                        ? "Correo electrónico"
                        : "Teléfono internacional"
                }}<input
                    v-model.trim="recipient"
                    @input="sent = false"
                    :type="channel === 'email' ? 'email' : 'tel'"
                    :placeholder="
                        channel === 'email'
                            ? 'cliente@ejemplo.com'
                            : '+51987654321'
                    "
                    required /></label
            ><Button :disabled="busy || sent"
                ><Send />{{ sent ? "En cola" : "Solicitar envío" }}</Button
            >
        </form></Modal
    >
</template>
