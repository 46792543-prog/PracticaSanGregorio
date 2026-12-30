@extends('layouts.admin')

@section('titulo', 'Inscribir a materias')
@section('subtitulo', $alumno->apellido . ', ' . $alumno->nombre)

@section('contenido')
    <x-sg.encabezado titulo="Inscribir a materias" :subtitulo="$alumno->apellido . ', ' . $alumno->nombre . ' · ' . $inscripcion->carrera->nombre_carrera" eyebrow="Alumnos · Cursada" icono="cap">
        <a href="{{ route('admin.alumnos.show', [$alumno, 'carrera' => $inscripcion->id_carrera]) }}" class="sg-btn sg-btn--borde"><x-sg.icono nombre="arrow-left" /> Volver a la ficha</a>
    </x-sg.encabezado>

    <div class="sg-aviso sg-aviso--alerta mb-6 sg-revelar">
        <x-sg.icono nombre="info" class="h-5 w-5 shrink-0" />
        <span>Los avisos en rojo son solo informativos — secretaría puede inscribir igual en casos excepcionales, confirmándolo abajo.</span>
    </div>

    <div class="sg-aviso sg-aviso--info mb-6 sg-revelar">
        <x-sg.icono nombre="refresh" class="h-5 w-5 shrink-0" />
        <span>
            Las materias marcadas <strong>Recursar</strong> son las que ya cursó y puede volver a cursar en {{ $anioLectivoActivo?->anio ?? 'el año lectivo activo' }}
            (quedó Libre, con final desaprobado o se le venció la regularidad). Podés tildar varias a la vez; el alumno pasa a figurar como <strong>Recursante</strong>.
        </span>
    </div>

    @error('recursar')
        <div class="sg-aviso sg-aviso--error mb-6 sg-revelar">
            <x-sg.icono nombre="alert" class="h-5 w-5 shrink-0" />
            <span>{{ $message }}</span>
        </div>
    @enderror
    @error('materias')
        <div class="sg-aviso sg-aviso--error mb-6 sg-revelar">
            <x-sg.icono nombre="alert" class="h-5 w-5 shrink-0" />
            <span>{{ $message }}</span>
        </div>
    @enderror

    @error('confirmar_bloqueo')
        <div class="sg-aviso sg-aviso--error mb-6 sg-revelar">
            <x-sg.icono nombre="alert" class="h-5 w-5 shrink-0" />
            <span>{{ $message }}</span>
        </div>
    @enderror

    <form method="POST" action="{{ route('admin.alumnos.materias.store', $alumno) }}">
        <input type="hidden" name="id_carrera" value="{{ $inscripcion->id_carrera }}">
        @csrf
        <div class="grid gap-6 lg:grid-cols-2" data-sg-escalonar>
            @foreach ($materias->groupBy('materia.anioCursada.nombre_anio') as $anio => $items)
                <section class="sg-card overflow-hidden">
                    <header class="sg-card__head">
                        <div class="sg-card__titulo">
                            <span class="sg-chip sg-chip--chico sg-chip--azul"><x-sg.icono nombre="book" /></span>
                            <h3>{{ $anio }}</h3>
                        </div>
                        <span class="sg-badge sg-badge--gris sg-badge--sin-punto">{{ count($items) }} materias</span>
                    </header>
                    <div class="p-3 space-y-1.5">
                        @foreach ($items as $item)
                            @php
                                [$materia, $bloqueo, $yaCursando, $puedeRecursar] = [$item['materia'], $item['bloqueo'], $item['yaCursando'], $item['puedeRecursar']];
                                $bloqueada = $yaCursando && ! $puedeRecursar;
                                $condicionPrevia = $yaCursando?->regularidad_vencida ? 'regularidad vencida' : \App\Models\CondicionAlumno::etiqueta($yaCursando?->condicion?->nombre_condicion);
                            @endphp
                            <label class="flex items-center justify-between gap-3 rounded-xl border border-transparent px-3 py-2.5 transition-colors has-[:checked]:border-[#4FC3F7] has-[:checked]:bg-blue-50 {{ $bloqueada ? 'opacity-50' : 'cursor-pointer hover:bg-slate-50' }}">
                                <span class="flex items-center gap-3 min-w-0">
                                    <input type="checkbox" name="{{ $puedeRecursar ? 'recursar[]' : 'materias[]' }}" value="{{ $materia->id_materia }}"
                                           @checked(in_array($materia->id_materia, old($puedeRecursar ? 'recursar' : 'materias', [])))
                                           @disabled($bloqueada)
                                           class="h-4 w-4 rounded border-slate-300 text-[#0B3D91] focus:ring-[#0B3D91]">
                                    <span class="min-w-0">
                                        <span class="block text-sm font-medium text-slate-700">{{ $materia->nombre }}</span>
                                        <span class="block text-xs text-slate-400">{{ $materia->periodo?->nombre_periodo }}</span>
                                    </span>
                                </span>
                                @if ($puedeRecursar)
                                    <span class="text-right">
                                        <span class="sg-badge sg-badge--azul">Recursar</span>
                                        <span class="block text-[11px] text-slate-400 mt-0.5">Cursada {{ $yaCursando->anioLectivo?->anio }}: {{ $condicionPrevia }}</span>
                                        @if ($bloqueo)
                                            <span class="block text-xs text-red-600 mt-0.5">{{ $bloqueo }}</span>
                                        @endif
                                    </span>
                                @elseif ($yaCursando)
                                    <span class="sg-badge sg-badge--gris">Ya tiene: {{ $yaCursando->condicion->nombre_condicion ?? '—' }}</span>
                                @elseif ($bloqueo)
                                    <span class="text-xs text-red-600 text-right max-w-[45%]">{{ $bloqueo }}</span>
                                @elseif (! empty($item['aviso']))
                                    <span class="text-xs text-amber-700 text-right max-w-[45%]">{{ $item['aviso'] }}</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div class="sticky bottom-4 mt-6 flex flex-wrap items-center justify-end gap-3 rounded-2xl bg-white/90 backdrop-blur border border-slate-200 p-3 shadow-lg sg-revelar">
            <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
                <input type="checkbox" name="confirmar_bloqueo" value="1" class="h-4 w-4 rounded border-slate-300 text-[#0B3D91] focus:ring-[#0B3D91]">
                Confirmar inscripción igual, a pesar del bloqueo
            </label>
            <a href="{{ route('admin.alumnos.show', [$alumno, 'carrera' => $inscripcion->id_carrera]) }}" class="sg-btn sg-btn--borde">Cancelar</a>
            <button type="submit" class="sg-btn sg-btn--primario">
                <x-sg.icono nombre="check-circle" /> Inscribir a las materias seleccionadas (cursar y recursar)
            </button>
        </div>
    </form>
@endsection
