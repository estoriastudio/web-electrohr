@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if (session('info'))
    <div class="alert alert-info alert-dismissible fade show" role="status">
        {{ session('info') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if($listen_for_livewire ?? false)
    <div id="hr-livewire-flash" class="alert d-none" role="status"></div>
    @push('scripts')
        <script>
            window.addEventListener('flash', ({detail}) => {
                const colors = {success: 'success', error: 'danger', info: 'info'};
                if (!Object.hasOwn(colors, detail?.type) || typeof detail.message !== 'string') return;

                const alert = document.getElementById('hr-livewire-flash');
                alert.className = `alert alert-${colors[detail.type]}`;
                alert.textContent = detail.message;
                alert.scrollIntoView({block: 'nearest'});
            });
        </script>
    @endpush
@endif