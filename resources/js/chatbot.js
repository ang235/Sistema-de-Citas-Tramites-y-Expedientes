window.asistenteSetc = function asistenteSetc() {
    return {
        open: false,
        input: '',
        loading: false,
        mensajes: [
            {
                role: 'assistant',
                content: '¡Hola! Soy el **Asistente Virtual Oficial de SETC**.\n\nPuedo orientarte con los **requisitos obligatorios** de trámites, reglas para agendar tu **cita en ventanilla**, estados de tu expediente y formatos de carga en PDF.\n\n¿En qué te puedo apoyar hoy?',
                time: 'Ahora'
            }
        ],
        sugerencias: [
            '¿Qué requisitos piden para Licencia de Funcionamiento?',
            '¿Cómo y cuándo puedo agendar una cita?',
            '¿Cuáles son todos los trámites disponibles?'
        ],

        toggleChat() {
            this.open = !this.open;
            if (this.open) {
                this.scrollToBottom();
            }
        },

        reiniciar() {
            this.mensajes = [
                {
                    role: 'assistant',
                    content: 'Conversación reiniciada. ¿Qué otra consulta sobre trámites o citas tienes?',
                    time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
                }
            ];
            this.sugerencias = [
                'Requisitos de Licencia de Funcionamiento',
                '¿Cómo agendar mi cita?',
                'Ver trámites disponibles'
            ];
            this.input = '';
        },

        async enviar(texto = null) {
            const query = (texto || this.input).trim();
            if (!query || this.loading) {
                return;
            }

            this.input = '';
            const horaActual = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

            this.mensajes.push({
                role: 'user',
                content: query,
                time: horaActual
            });

            this.loading = true;
            this.scrollToBottom();

            try {
                const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                const token = tokenMeta ? tokenMeta.getAttribute('content') : '';
                const chatUrl = this.$el?.dataset?.chatUrl || '/asistente/chat';

                const formData = new FormData();
                formData.append('mensaje', query);
                formData.append('_token', token);
                const historialSlice = this.mensajes.slice(-6).map((m) => ({ role: m.role, content: m.content }));
                historialSlice.forEach((item, i) => {
                    formData.append(`historial[${i}][role]`, item.role);
                    formData.append(`historial[${i}][content]`, item.content);
                });

                const res = await fetch(chatUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': token,
                        'Accept': 'application/json'
                    },
                    body: formData
                });

                const data = await res.json();
                if (data && data.success) {
                    this.mensajes.push({
                        role: 'assistant',
                        content: data.respuesta,
                        time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
                    });
                    if (data.sugerencias && data.sugerencias.length) {
                        this.sugerencias = data.sugerencias;
                    }
                } else {
                    this.mensajes.push({
                        role: 'assistant',
                        content: 'Disculpa, no pude procesar tu consulta en este momento. Por favor intenta de nuevo.',
                        time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
                    });
                }
            } catch (e) {
                this.mensajes.push({
                    role: 'assistant',
                    content: 'Ocurrió un error al conectar con el asistente. Verifica tu conexión de red.',
                    time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
                });
            } finally {
                this.loading = false;
                this.scrollToBottom();
            }
        },

        scrollToBottom() {
            this.$nextTick(() => {
                const box = document.getElementById('chatbot-messages-container');
                if (box) {
                    box.scrollTop = box.scrollHeight;
                }
            });
        },

        renderMarkdown(text) {
            if (!text) {
                return '';
            }
            let safe = String(text)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');

            safe = safe.replace(/### (.*?)(?:\n|$)/g, '<h4 class="font-bold text-xs text-[#001229] dark:text-blue-300 mt-2 mb-1 flex items-center gap-1">$1</h4>');
            safe = safe.replace(/\*\*(.*?)\*\*/g, '<strong class="font-bold text-slate-900 dark:text-white">$1</strong>');
            safe = safe.replace(/\*(.*?)\*/g, '<em class="italic text-slate-600 dark:text-slate-300">$1</em>');
            safe = safe.replace(/`([^`]+)`/g, '<code class="px-1.5 py-0.2 rounded bg-slate-100 dark:bg-slate-800 text-[10px] font-mono text-blue-600 dark:text-blue-400 border border-slate-200 dark:border-slate-700">$1</code>');
            safe = safe.replace(/\[([^\]]+)\]\(([^)]+)\)/g, (_, label, rawUrl) => {
                const url = String(rawUrl || '').trim();
                const isSafeRelative = /^\/(?!\/)[^\s"'<>\\]*$/.test(url);
                const isSafeHttp = /^https?:\/\/[^\s"'<>\\]+$/i.test(url);

                if (!isSafeRelative && !isSafeHttp) {
                    return label;
                }

                const extraAttrs = isSafeHttp ? ' target="_blank" rel="noopener noreferrer"' : '';
                return `<a href="${url}"${extraAttrs} class="text-[#0051d5] dark:text-blue-400 font-semibold underline hover:text-blue-700 transition-colors">${label}</a>`;
            });
            safe = safe.replace(/^\* (.*?)$/gm, '<div class="flex items-start gap-1.5 my-0.5"><span class="text-blue-500 dark:text-blue-400 mt-0.5">•</span><span>$1</span></div>');
            safe = safe.replace(/^(\d+)\. (.*?)$/gm, '<div class="flex items-start gap-1.5 my-0.5"><span class="font-mono text-blue-600 dark:text-blue-400 font-bold">$1.</span><span>$2</span></div>');
            safe = safe.replace(/\n\n/g, '<div class="my-1.5"></div>');
            safe = safe.replace(/\n/g, '<br/>');

            return safe;
        }
    };
};
