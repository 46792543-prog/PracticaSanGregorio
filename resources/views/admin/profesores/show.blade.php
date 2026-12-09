@extends('layouts.admin')

@section('titulo', 'Ficha del profesor')

@section('contenido')
    @php
        $colorEstado = ['Activa' => 'sg-badge--verde', 'Por vencer' => 'sg-badge--amarillo', 'Vencida' => 'sg-badge--rojo', 'Finalizada' => 'sg-badge--gris'];
        $colorTipo = ['Titular' => 'sg-badge--amarillo', 'Interino' => 'sg-badge--azul', 'Suplente' => 'sg-badge--rojo', 'Provisional' => 'sg-badge--gris'];
        $persona = $profesor->persona;
    @endphp

    <a href="{{ route('admin.profesores.index') }}" class="sg-link mb-4 sg-revelar"><x-sg.icono nombre="arrow-left" class="!h-4 !w-4" /> Volver al listado</a>

    {{-- Cabecera de la ficha --}}
    <section class="sg-card sg-revelar overflow-hidden mb-6">
        <div class="h-24 bg-gradient-to-r from-[#082A66] via-[#0B3D91] to-[#4FC3F7] relative overflow-hidden">
            <span class="absolute -right-10 -top-16 h-48 w-48 rounded-full border-[14px] border-[#FFC107]/25"></span>
            <span class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 1px 1px, white 1px, transparent 0); background-size: 18px 18px;"></span>
        </div>
        <div class="relative px-6 pb-6 flex items-end justify-between flex-wrap gap-5">
            <div class="flex items-end gap-4 min-w-0">
                <span class="sg-avatar sg-avatar--grande sg-avatar--marca h-20 w-20 shrink-0 -mt-10 text-2xl ring-4 ring-white shadow-lg">
                    {{ mb_substr($profesor->nombre, 0, 1) }}{{ mb_substr($profesor->apellido, 0, 1) }}
                </span>
                <div class="pt-3 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="font-display font-extrabold text-xl text-slate-900">{{ $profesor->apellido }}, {{ $profesor->nombre }}</h1>
                        <span class="sg-badge {{ $profesor->activo ? 'sg-badge--verde' : 'sg-badge--rojo' }}">{{ $profesor->activo ? 'Activo' : 'Dado de baja' }}</span>
                    </div>
                    <p class="text-sm text-slate-500 mt-0.5">DNI {{ $profesor->dni }}@if ($profesor->cuil) · CUIL {{ $profesor->cuil_formateado }}@endif</p>
                </div>
            </div>
            <div class="flex gap-2 flex-wrap">
                @if ($profesor->activo)
                    <form method="POST" action="{{ route('admin.profesores.baja', $profesor) }}" data-confirm="¿Dar de baja a este profesor? Ya no va a poder asignarse a nuevas materias ni tribunales.">
                        @csrf @method('PUT')
                        <button type="submit" class="sg-btn sg-btn--peligro sg-btn--chico"><x-sg.icono nombre="user-minus" /> Dar de baja</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.profesores.reactivar', $profesor) }}">
                        @csrf @method('PUT')
                        <button type="submit" class="sg-btn sg-btn--verde sg-btn--chico"><x-sg.icono nombre="refresh" /> Reactivar</button>
                    </form>
                @endif
            </div>
        </div>
    </section>

    <div class="grid lg:grid-cols-3 gap-6 mb-6">
        <div class="sg-card p-5">
            <div class="flex items-center gap-3 mb-4">
                <span class="sg-chip sg-chip--chico sg-chip--azul"><x-sg.icono nombre="user" /></span>
                <h3 class="font-display font-bold text-slate-800 text-sm">Datos personales</h3>
            </div>
            <dl class="text-sm space-y-3">
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Sexo</dt><dd class="text-slate-700 font-medium">{{ \App\Models\Profesor::SEXOS[$profesor->sexo] ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Email</dt><dd class="text-slate-700 font-medium truncate">{{ $profesor->email ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Teléfono</dt><dd class="text-slate-700 font-medium">{{ $persona->telefono ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Fecha de nacimiento</dt><dd class="text-slate-700 font-medium">{{ \App\Support\FechaEsp::corta($persona->fecha_nacimiento) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Domicilio</dt><dd class="text-slate-700 font-medium text-right">{{ $persona->direccion ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Localidad</dt><dd class="text-slate-700 font-medium">{{ $persona->localidadDomicilio?->nombre ?? '—' }}</dd></div>
            </dl>
        </div>
        <div class="sg-card p-5">
            <div class="flex items-center gap-3 mb-4">
                <span class="sg-chip sg-chip--chico sg-chip--amarillo"><x-sg.icono nombre="briefcase" /></span>
                <h3 class="font-display font-bold text-slate-800 text-sm">Datos laborales</h3>
            </div>
            <dl class="text-sm space-y-2.5">
                <div class="flex justify-between"><dt class="text-slate-400">Condición</dt><dd><span class="sg-badge sg-badge--sin-punto {{ ['Titular' => 'sg-badge--azul', 'Interino' => 'sg-badge--verde'][$profesor->condicion] ?? 'sg-badge--amarillo' }}">{{ $profesor->condicion }}</span></dd></div>
                <div class="flex justify-between"><dt class="text-slate-400">Fecha de ingreso</dt><dd class="text-slate-700 font-medium">{{ \App\Support\FechaEsp::corta($profesor->fecha_ingreso) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-400">Antigüedad</dt><dd class="text-slate-700 font-medium">{{ $profesor->antiguedad ?? '—' }}</dd></div>
            </dl>
            <p class="text-xs font-bold text-slate-400 uppercase tracking-wide mt-4 mb-2">Especialidades</p>
            <div class="flex flex-wrap gap-1">
                @forelse ($profesor->especialidades as $especialidad)
                    <span class="sg-badge sg-badge--celeste sg-badge--sin-punto">{{ $especialidad->nombre_especialidad }}</span>
                @empty
                    <span class="text-slate-400 text-sm">—</span>
                @endforelse
            </div>
        </div>
        <div class="sg-card p-5">
            <div class="flex items-center gap-3 mb-4">
                <span class="sg-chip sg-chip--chico sg-chip--verde"><x-sg.icono nombre="cap" /></span>
                <h3 class="font-display font-bold text-slate-800 text-sm">Títulos</h3>
            </div>
            <div class="flex flex-wrap gap-1.5">
                @forelse ($profesor->titulos as $titulo)
                    <span class="sg-badge sg-badge--azul sg-badge--sin-punto">{{ $titulo->nombre }}@if ($titulo->nivel) · {{ $titulo->nivel }}@endif</span>
                @empty
                    <span class="text-slate-400 text-sm">Sin títulos cargados.</span>
                @endforelse
            </div>
        </div>
    </div>

    <x-sg.tarjeta titulo="Materias que dicta" subtitulo="Se le paga por cada materia designada — el precio de cada una se configura en Liquidación por materia" icono="book" tono="azul" class="mb-6" :cuerpo="false">
        <div class="overflow-x-auto">
            <table class="sg-tabla">
                <thead>
                    <tr><th>Materia</th><th>Precio/mes</th><th>Tipo</th><th>Alta / Baja</th><th>Estado</th><th style="text-align:center">Acciones</th></tr>
                </thead>
                <tbody class="sg-filas">
                    @forelse ($designaciones as $d)
                        <tr class="{{ in_array($d->estado, ['Finalizada', 'Vencida'], true) ? 'opacity-60' : '' }}">
                            <td>
                                <p class="font-semibold text-slate-700">{{ $d->materia->nombre }}</p>
                                <p class="text-xs text-slate-400">{{ $d->materia->carrera->nombre_carrera }} · {{ $d->materia->anioCursada?->nombre_anio }}{{ $d->resolucion ? ' · Res. ' . $d->resolucion : '' }}</p>
                            </td>
                            <td class="font-semibold text-[#0B3D91] whitespace-nowrap">{{ $d->materia->precio_mensual !== null ? '$ ' . number_format($d->materia->precio_mensual, 0, ',', '.') : '—' }}</td>
                            <td><span class="sg-badge sg-badge--sin-punto {{ $colorTipo[$d->tipo] ?? 'sg-badge--gris' }}">{{ $d->tipo }}</span></td>
                            <td class="text-xs text-slate-500 whitespace-nowrap">
                                {{ \App\Support\FechaEsp::corta($d->fecha_alta) ?? '—' }}<br>
                                {{ $d->fecha_baja ? 'hasta ' . \App\Support\FechaEsp::corta($d->fecha_baja) : 'sin fecha de baja' }}
                            </td>
                            <td><span class="sg-badge {{ $colorEstado[$d->estado] }}">{{ $d->estado }}</span></td>
                            <td><div class="flex justify-center gap-1">
                                @if ($d->activa)
                                    <form method="POST" action="{{ route('admin.profesores.designaciones.finalizar', [$profesor, $d]) }}" data-confirm="¿Finalizar la materia {{ $d->materia->nombre }}?">
                                        @csrf @method('PUT')
                                        <button type="submit" title="Finalizar" class="h-8 w-8 grid place-items-center rounded-lg text-slate-400 hover:bg-amber-50 hover:text-amber-600"><x-sg.icono nombre="ban" class="h-4 w-4" /></button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.profesores.designaciones.destroy', [$profesor, $d]) }}" data-confirm="¿Quitar esta materia? No se puede deshacer.">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Quitar" class="h-8 w-8 grid place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600"><x-sg.icono nombre="trash" class="h-4 w-4" /></button>
                                </form>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-sg.vacio icono="book">Todavía no tiene ninguna materia asignada.</x-sg.vacio></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Agregar una materia nueva --}}
        <div class="p-5 border-t border-slate-100">
            <p class="text-xs font-bold text-slate-400 uppercase tracking-wide mb-3">Agregar materia</p>
            <form method="POST" action="{{ route('admin.profesores.designaciones.store', $profesor) }}" id="form-agregar-designacion" class="space-y-3">
                @csrf
                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="sg-label">Carrera</label>
                        <select id="input-nueva-carrera" class="sg-input w-full">
                            <option value="">Elegir carrera...</option>
                            @foreach ($carrerasAsignacion as $carrera)
                                <option value="{{ $carrera->id_carrera }}">{{ $carrera->nombre_carrera }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="sg-label">Materia</label>
                        <select name="id_materia" id="input-nueva-materia" required disabled class="sg-input w-full">
                            <option value="">Primero elegí la carrera</option>
                            @foreach ($materiasPorCarreraAsignacion->flatten() as $materia)
                                <option value="{{ $materia->id_materia }}" data-carrera="{{ $materia->id_carrera }}" data-resolucion="{{ $materia->plan?->resolucion_ministerial }}" data-practica="{{ $materia->es_taller ? 1 : 0 }}" data-label="{{ $materia->nombre }} · {{ $materia->anioCursada->nombre_anio }}" hidden>{{ $materia->nombre }} · {{ $materia->anioCursada->nombre_anio }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid sm:grid-cols-4 gap-3">
                    <div>
                        <label class="sg-label">Tipo</label>
                        <select name="tipo" class="sg-input w-full">
                            @foreach (\App\Models\AsignacionProfesorMateria::TIPOS as $tipo)
                                <option value="{{ $tipo }}" @selected($tipo === 'Titular')>{{ $tipo }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="sg-label">Año lectivo</label>
                        <select name="id_anio_lectivo" id="input-nueva-anio" class="sg-input w-full">
                            @foreach ($aniosLectivos as $anio)
                                <option value="{{ $anio->id_anio_lectivo }}" @selected($anio->id_anio_lectivo === $anioLectivo?->id_anio_lectivo)>{{ $anio->anio }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="sg-label">Fecha de alta</label>
                        <input type="date" name="fecha_alta" value="{{ now()->toDateString() }}" required class="sg-input w-full">
                    </div>
                    <div>
                        <label class="sg-label">Resolución</label>
                        <input type="text" name="resolucion_numero" id="input-nueva-resolucion" maxlength="25" placeholder="Sin resolución" class="sg-input w-full">
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="sg-btn sg-btn--azul sg-btn--chico"><x-sg.icono nombre="plus" /> Agregar materia</button>
                </div>
            </form>
        </div>
    </x-sg.tarjeta>

    <script>
        (function () {
            const selectCarrera = document.getElementById('input-nueva-carrera');
            const selectMateria = document.getElementById('input-nueva-materia');
            const selectAnio = document.getElementById('input-nueva-anio');
            const inputResolucion = document.getElementById('input-nueva-resolucion');
            if (!selectCarrera || !selectMateria) return;

            const ocupacion = @json($ocupacionMaterias);
            const idProfesorActual = {{ $profesor->id_profesor }};

            // Materias no prácticas ya designadas (a este u otro profesor) ese año: no se ofrecen.
            function actualizarOcupacion() {
                const anio = selectAnio.value;
                [...selectMateria.options].slice(1).forEach((o) => {
                    if (o.dataset.practica === '1') { o.disabled = false; o.textContent = o.dataset.label; return; }
                    const ocupantes = ocupacion[o.value + '-' + anio];
                    if (!ocupantes) { o.disabled = false; o.textContent = o.dataset.label; return; }
                    const esEsteProfesor = ocupantes.some((d) => d.id_profesor === idProfesorActual);
                    o.disabled = true;
                    o.textContent = o.dataset.label + (esEsteProfesor ? ' — ya la dicta este profesor' : ' — ocupada por ' + ocupantes[0].nombre);
                });
                if (selectMateria.selectedOptions[0]?.disabled) selectMateria.value = '';
            }

            selectCarrera.addEventListener('change', () => {
                const carrera = selectCarrera.value;
                selectMateria.disabled = !carrera;
                selectMateria.options[0].textContent = carrera ? 'Elegir materia...' : 'Primero elegí la carrera';
                [...selectMateria.options].slice(1).forEach((o) => { o.hidden = o.dataset.carrera !== carrera; });
                if (selectMateria.selectedOptions[0]?.hidden) selectMateria.value = '';
                inputResolucion.value = '';
            });

            selectAnio.addEventListener('change', actualizarOcupacion);
            actualizarOcupacion();

            // Al elegir la materia, precarga la resolución del plan (se puede editar igual).
            selectMateria.addEventListener('change', () => {
                inputResolucion.value = selectMateria.selectedOptions[0]?.dataset.resolucion ?? '';
            });
        })();
    </script>
@endsection
