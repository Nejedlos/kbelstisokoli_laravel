<div id="dnes-v-klubu" class="scroll-mt-24"
    data-today-events="{{ route('public.home.today-events', ['lang' => app()->getLocale()], absolute: false) }}"
    x-data="{
        timer: null,
        markup: null,
        async refresh() {
            try {
                const response = await fetch(this.$el.dataset.todayEvents, { cache: 'no-store', credentials: 'omit' });
                if (!response.ok) return;
                const markup = (await response.text()).trim();
                if (markup !== this.markup) {
                    this.markup = markup;
                    this.$el.innerHTML = markup;
                }
            } catch {
                /* Retry a failed refresh while the block is mounted. */
            } finally {
                if (this.$el.isConnected) this.timer = setTimeout(() => this.refresh(), 55000);
            }
        },
        init() {
            this.refresh();
        },
        destroy() {
            clearTimeout(this.timer);
        }
    }"
></div>
