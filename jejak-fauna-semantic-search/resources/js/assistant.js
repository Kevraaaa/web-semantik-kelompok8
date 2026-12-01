import { askJejakFaunaAssistant } from './api.js';

function setupAssistant() {
    const widget = document.querySelector('[data-assistant-widget]');
    if (!widget) return;

    const toggle = widget.querySelector('[data-assistant-toggle]');
    const close = widget.querySelector('[data-assistant-close]');
    const panel = widget.querySelector('[data-assistant-panel]');
    const messages = widget.querySelector('[data-assistant-messages]');
    const form = widget.querySelector('[data-assistant-form]');
    const input = widget.querySelector('[data-assistant-input]');
    const submit = widget.querySelector('[data-assistant-submit]');
    const error = widget.querySelector('[data-assistant-error]');
    let isSubmitting = false;

    const scrollToLatest = () => {
        messages.scrollTop = messages.scrollHeight;
    };

    const addMessage = (content, isUser = false) => {
        const bubble = document.createElement('div');
        bubble.className = isUser
            ? 'max-w-[90%] justify-self-end rounded-2xl rounded-tr-sm bg-fig-leaf px-4 py-3 text-sm leading-6 text-white'
            : 'max-w-[90%] justify-self-start rounded-2xl rounded-tl-sm border border-soft bg-[var(--surface-raised)] px-4 py-3 text-sm leading-6';

        const text = document.createElement('p');
        text.className = 'whitespace-pre-wrap break-words';
        text.textContent = content;
        bubble.append(text);
        messages.append(bubble);
        scrollToLatest();

        return bubble;
    };

    const addSources = (bubble, sources = []) => {
        if (!Array.isArray(sources) || sources.length === 0) return;

        const sourceList = document.createElement('ul');
        sourceList.className = 'mt-3 grid gap-1 border-t border-soft pt-2 text-xs';

        sources.forEach((source) => {
            const item = document.createElement('li');
            item.className = 'text-muted';
            const label = source.fauna ? `${source.fauna} · ${source.name}` : source.name;

            if (source.url) {
                const link = document.createElement('a');
                link.className = 'text-fresh-grown underline decoration-fresh-grown/40 underline-offset-2 hover:decoration-fresh-grown';
                link.href = source.url;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.textContent = label;
                item.append(link);
            } else {
                item.textContent = label;
            }

            sourceList.append(item);
        });

        bubble.append(sourceList);
        scrollToLatest();
    };

    const setError = (message = '') => {
        error.textContent = message;
        error.classList.toggle('hidden', message === '');
    };

    const setPanelOpen = (isOpen) => {
        panel.classList.toggle('hidden', !isOpen);
        panel.classList.toggle('flex', isOpen);
        toggle.setAttribute('aria-expanded', String(isOpen));
    };

    toggle.addEventListener('click', () => {
        setPanelOpen(panel.classList.contains('hidden'));
    });
    close.addEventListener('click', () => {
        setPanelOpen(false);
        toggle.focus();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (isSubmitting) return;

        const question = input.value.trim();
        if (question.length < 2 || question.length > 500) {
            setError('Pertanyaan harus berisi 2 sampai 500 karakter.');
            return;
        }

        isSubmitting = true;
        setError();
        addMessage(question, true);
        input.value = '';
        input.disabled = true;
        submit.disabled = true;

        const loading = addMessage('Sedang mencari jawaban di knowledge base…');
        loading.setAttribute('role', 'status');
        loading.classList.add('animate-pulse');

        try {
            const result = await askJejakFaunaAssistant(question);
            loading.remove();

            if (typeof result.answer !== 'string') {
                throw new Error('Format jawaban tidak dikenali. Silakan coba lagi.');
            }

            const answer = addMessage(result.answer);
            addSources(answer, result.sources);
        } catch (requestError) {
            loading.remove();
            setError(requestError instanceof Error
                ? requestError.message
                : 'Chatbot tidak dapat dihubungi. Silakan coba lagi.');
        } finally {
            isSubmitting = false;
            input.disabled = false;
            submit.disabled = false;
            input.focus();
        }
    });

    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.classList.contains('hidden')) {
            setPanelOpen(false);
            toggle.focus();
        }
    });
}

setupAssistant();
