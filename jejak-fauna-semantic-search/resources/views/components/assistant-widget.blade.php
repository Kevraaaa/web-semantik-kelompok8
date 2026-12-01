<div data-assistant-widget>
    <button
        class="fixed bottom-5 right-5 z-[60] inline-flex min-h-14 items-center gap-3 rounded-full border border-fresh-grown/30 bg-fig-leaf px-5 text-sm font-semibold text-white shadow-2xl transition hover:-translate-y-0.5 hover:bg-fig-leaf/90 focus-visible:outline-offset-4"
        type="button"
        data-assistant-toggle
        aria-expanded="false"
        aria-controls="jejak-fauna-assistant-panel"
    >
        <span class="grid size-8 place-items-center rounded-full bg-white/15 text-lg" aria-hidden="true">❧</span>
        <span>Jejak Fauna Assistant</span>
    </button>

    <section
        id="jejak-fauna-assistant-panel"
        class="fixed inset-x-3 bottom-3 z-[70] hidden h-[min(42rem,calc(100dvh-1.5rem))] flex-col overflow-hidden rounded-3xl border border-soft surface shadow-2xl sm:inset-x-auto sm:bottom-24 sm:right-6 sm:h-[min(38rem,calc(100dvh-8rem))] sm:w-[min(24rem,calc(100vw-3rem))]"
        data-assistant-panel
        aria-label="Percakapan Jejak Fauna Assistant"
    >
        <header class="flex items-center justify-between gap-3 border-b border-soft bg-[var(--surface-raised)] px-4 py-4">
            <div class="flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-full bg-fig-leaf/35 text-xl text-fresh-grown" aria-hidden="true">❧</span>
                <div>
                    <h2 class="font-display text-lg">Jejak Fauna Assistant</h2>
                    <p class="text-xs text-muted">Jawaban dari knowledge base fauna</p>
                </div>
            </div>
            <button
                class="grid size-9 place-items-center rounded-full border border-soft text-lg text-muted transition hover:text-white"
                type="button"
                data-assistant-close
                aria-label="Tutup chatbot"
            >×</button>
        </header>

        <div
            class="grid flex-1 content-start gap-3 overflow-y-auto p-4"
            data-assistant-messages
            role="log"
            aria-live="polite"
            aria-relevant="additions text"
            aria-label="Pesan percakapan"
        >
            <div class="max-w-[90%] justify-self-start rounded-2xl rounded-tl-sm border border-soft bg-[var(--surface-raised)] px-4 py-3 text-sm leading-6">
                Halo! Saya Jejak Fauna Assistant. Tanyakan habitat, makanan, deskripsi, status, ancaman, atau kelompok fauna Kalimantan yang tercatat di knowledge base.
            </div>
        </div>

        <p class="mx-4 mb-2 hidden rounded-xl border border-rose-300/25 bg-rose-950/30 px-3 py-2 text-xs leading-5 text-rose-100" data-assistant-error role="alert"></p>

        <form class="grid gap-2 border-t border-soft bg-[var(--surface)] p-3" data-assistant-form>
            <label class="sr-only" for="jejak-fauna-assistant-question">Tulis pertanyaan</label>
            <div class="flex items-end gap-2">
                <textarea
                    class="field max-h-32 min-h-12 resize-y rounded-2xl py-3 text-sm"
                    id="jejak-fauna-assistant-question"
                    name="question"
                    data-assistant-input
                    rows="1"
                    minlength="2"
                    maxlength="500"
                    placeholder="Tulis pertanyaan tentang fauna..."
                    required
                ></textarea>
                <button
                    class="btn-primary min-h-12 w-12 shrink-0 rounded-2xl p-0 text-lg"
                    type="submit"
                    data-assistant-submit
                    aria-label="Kirim pertanyaan"
                >↑</button>
            </div>
            <p class="px-1 text-[.68rem] leading-4 text-muted">Maksimal 500 karakter. Jawaban mengikuti data yang tersedia.</p>
        </form>
    </section>
</div>
