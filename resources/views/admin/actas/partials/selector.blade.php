{{-- Elige qué acta se ve (regulares o libres, nunca mezclados) y en qué orden aparecen los alumnos. --}}
<div class="sg-revelar flex flex-wrap items-center justify-between gap-3 mb-6">
    <div class="inline-flex rounded-xl bg-slate-100 p-1">
        @foreach ([\App\Models\InscripcionMesa::REGULAR => 'Alumnos regulares', \App\Models\InscripcionMesa::LIBRE => 'Alumnos libres'] as $valor => $texto)
            <a href="{{ request()->fullUrlWithQuery(['condicion' => $valor]) }}"
               @class([
                   'inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition',
                   'bg-white text-[#0B3D91] shadow-sm' => $condicion === $valor,
                   'text-slate-500 hover:text-slate-700' => $condicion !== $valor,
               ])>
                {{ $texto }}
                <span class="sg-badge sg-badge--sin-punto {{ $valor === 'libre' ? 'sg-badge--rojo' : 'sg-badge--azul' }} !py-0">{{ $cantidadPorCondicion[$valor] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <div class="flex items-center gap-2 text-sm">
        <span class="text-slate-500">Ordenar:</span>
        <div class="inline-flex rounded-xl bg-slate-100 p-1">
            @foreach (['alfabetico' => 'Alfabético (apellido)', 'inscripcion' => 'Orden de inscripción'] as $valor => $texto)
                <a href="{{ request()->fullUrlWithQuery(['orden' => $valor]) }}"
                   @class([
                       'rounded-lg px-3 py-1.5 font-semibold transition',
                       'bg-white text-[#0B3D91] shadow-sm' => $orden === $valor,
                       'text-slate-500 hover:text-slate-700' => $orden !== $valor,
                   ])>{{ $texto }}</a>
            @endforeach
        </div>
    </div>
</div>
