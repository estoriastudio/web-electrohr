@props(['code' => null, 'missing' => false])
{{-- Etiqueta de incidencia con el mismo color en captura, revisión y nómina (como el prototipo v6). --}}
@php
    $definition = $code ? (\App\Models\WorkerAttendance::INCIDENTS[$code] ?? null) : null;
    $tone = $missing ? 'pending' : ($definition['tone'] ?? 'other');
    $text = $missing ? 'Sin captura' : ($definition['abbreviation'] ?? '—');
    $title = $missing ? 'Sin captura' : ($definition['label'] ?? 'Sin incidencia');
@endphp
<span {{ $attributes->merge(['class' => "inc inc-{$tone}", 'title' => $title]) }}>{{ $text }}</span>
