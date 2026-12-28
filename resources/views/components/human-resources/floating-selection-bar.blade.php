{{--
    Barra flotante de acciones en grupo (componente propio: el UI Kit no la trae).
    Aparece al marcar algún checkbox que coincida con `selector`; las acciones van en el slot.
    Un `[data-select-all]` en la página marca o desmarca todos.
--}}
@props(['selector'])

{{-- Deja hueco al final de la página para que la barra no tape la última fila ni la paginación. --}}
<div class="d-none pt-5 pb-4" data-selection-spacer></div>
<div class="position-fixed bottom-0 start-0 end-0 d-none d-flex justify-content-center px-3 pe-none" style="z-index: 1030" data-selection-bar>
    <div class="card shadow-lg pe-auto mb-3" data-bs-theme="dark" role="region" aria-label="Acciones para la selección">
        <div class="card-body py-2 d-flex flex-wrap gap-2 align-items-center justify-content-center">
            <span class="fw-semibold me-2" aria-live="polite" data-selection-count></span>
            {{ $slot }}
            <button type="button" class="btn btn-link btn-sm" data-selection-clear>Cancelar</button>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const selector = @json($selector);
            const boxes = () => [...document.querySelectorAll(selector)];
            const bar = document.querySelector('[data-selection-bar]');
            const spacer = document.querySelector('[data-selection-spacer]');
            const all = document.querySelector('[data-select-all]');
            const setAll = (checked) => boxes().forEach((box) => {
                box.checked = checked;
                box.dispatchEvent(new Event('change', { bubbles: true }));
            });
            const refresh = () => {
                const count = boxes().filter((box) => box.checked).length;
                bar.classList.toggle('d-none', count === 0);
                spacer.classList.toggle('d-none', count === 0);
                bar.querySelector('[data-selection-count]').textContent = `${count} ${count === 1 ? 'seleccionada' : 'seleccionadas'}`;
                if (all) {
                    all.checked = count > 0 && count === boxes().length;
                    all.indeterminate = count > 0 && count < boxes().length;
                }
            };

            document.addEventListener('change', (event) => {
                if (event.target.matches(selector)) refresh();
            });
            all?.addEventListener('change', () => setAll(all.checked));
            bar.querySelector('[data-selection-clear]').addEventListener('click', () => setAll(false));
            refresh();
        });
    </script>
@endpush
