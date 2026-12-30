@extends('layouts.admin')

@section('titulo', 'Editar mesa de examen')
@section('subtitulo', 'Gestión académica / Configurar mesa')

@section('contenido')
    <x-sg.encabezado titulo="Editar mesa de examen" subtitulo="Gestión académica · Configurar mesa" eyebrow="Mesas de examen" icono="clipboard">
        <a href="{{ route('admin.mesas.index') }}" class="sg-btn sg-btn--borde"><x-sg.icono nombre="arrow-left" /> Volver</a>
    </x-sg.encabezado>

    <div class="grid gap-6 xl:grid-cols-3 items-start">
    <div class="sg-card sg-revelar xl:col-span-2">
        <div class="sg-card__head">
            <div class="sg-card__titulo">
                <span class="sg-chip sg-chip--azul"><x-sg.icono nombre="pencil" /></span>
                <div><h3>Modificá los datos de la mesa programada</h3><p>Los campos con * son obligatorios</p></div>
            </div>
        </div>
        <div class="sg-card__body">

        <form method="POST" action="{{ route('admin.mesas.update', $mesa) }}" class="space-y-5" id="form-mesa">
            @csrf
            @method('PUT')
            <div class="flex items-center gap-3 pt-2">
                <span class="sg-chip sg-chip--chico sg-chip--violeta"><x-sg.icono nombre="calendar" /></span>
                <p class="font-display font-bold text-sm text-slate-800">Ciclo lectivo</p>
                <span class="h-px flex-1 bg-gradient-to-r from-slate-200 to-transparent"></span>
            </div>
            <div>
                <label class="sg-label">CICLO LECTIVO DE LA MESA *</label>
                <select name="id_anio_lectivo" required class="sg-input w-full">
                    @foreach ($aniosLectivos as $anioOpcion)
                        <option value="{{ $anioOpcion->id_anio_lectivo }}" @selected(old('id_anio_lectivo', $anioSugerido?->id_anio_lectivo) == $anioOpcion->id_anio_lectivo)>
                            {{ $anioOpcion->anio }}{{ $anioOpcion->anio > now()->year ? ' (próximo ciclo)' : '' }}{{ $anioOpcion->estadoAnio?->nombre_estado === 'Cerrado' ? ' (cerrado)' : '' }}
                        </option>
                    @endforeach
                </select>
                <p class="text-xs text-slate-400 mt-1">Podés programar mesas de ciclos lectivos futuros. Si el año que necesitás no aparece, Dirección lo crea en Configuración → Años lectivos.</p>
                @error('id_anio_lectivo')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="flex items-center gap-3 pt-2">
                <span class="sg-chip sg-chip--chico sg-chip--azul"><x-sg.icono nombre="book" /></span>
                <p class="font-display font-bold text-sm text-slate-800">Materia</p>
                <span class="h-px flex-1 bg-gradient-to-r from-slate-200 to-transparent"></span>
            </div>
            <div>
                <label class="sg-label">CARRERA *</label>
                <select id="id_carrera_filtro" required class="sg-input w-full">
                    <option value="">Seleccionar carrera...</option>
                    @foreach ($carreras as $carrera)
                        <option value="{{ $carrera->id_carrera }}" @selected($mesa->materia->id_carrera == $carrera->id_carrera)>{{ $carrera->nombre_carrera }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="sg-label">SELECCIONAR MATERIA *</label>
                <select name="id_materia" id="id_materia" required class="sg-input w-full">
                    @foreach ($carreras->firstWhere('id_carrera', $mesa->materia->id_carrera)->materias ?? [] as $materia)
                        <option value="{{ $materia->id_materia }}" @selected(old('id_materia', $mesa->id_materia) == $materia->id_materia)>{{ $materia->nombre }}{{ $materia->anioCursada ? ' (' . $materia->anioCursada->nombre_anio . ')' : '' }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <span class="sg-chip sg-chip--chico sg-chip--celeste"><x-sg.icono nombre="calendar" /></span>
                <p class="font-display font-bold text-sm text-slate-800">Fechas</p>
                <span class="h-px flex-1 bg-gradient-to-r from-slate-200 to-transparent"></span>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="sg-label">APERTURA DE INSCRIPCIÓN *</label>
                    <input type="date" name="fecha_inicio_inscripcion" id="fecha_inicio_inscripcion" required
                           value="{{ old('fecha_inicio_inscripcion', $mesa->fecha_inicio_inscripcion->format('Y-m-d')) }}"
                           class="sg-input w-full">
                </div>
                <div>
                    <label class="sg-label">CIERRE DE INSCRIPCIÓN *</label>
                    <input type="date" name="fecha_fin_inscripcion" id="fecha_fin_inscripcion" required
                           value="{{ old('fecha_fin_inscripcion', $mesa->fecha_fin_inscripcion->format('Y-m-d')) }}"
                           class="sg-input w-full">
                </div>
            </div>

            <div>
                <label class="sg-label">FECHA DEL EXAMEN *</label>
                <input type="date" name="fecha_examen" id="fecha_examen" required
                       value="{{ old('fecha_examen', $mesa->fecha_examen->format('Y-m-d')) }}"
                       class="sg-input w-full sm:w-64">
                <p class="sg-ayuda">Debe ser al menos una semana después de la apertura de inscripción.</p>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <span class="sg-chip sg-chip--chico sg-chip--amarillo"><x-sg.icono nombre="settings" /></span>
                <p class="font-display font-bold text-sm text-slate-800">Organización</p>
                <span class="h-px flex-1 bg-gradient-to-r from-slate-200 to-transparent"></span>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="sg-label">TURNO EXAMEN *</label>
                    <div class="flex gap-2">
                        <select name="id_turno" id="id_turno" required class="sg-input min-w-0 flex-1">
                            <option value="">Seleccionar...</option>
                            @foreach ($turnos as $t)
                                <option value="{{ $t->id_turno }}" data-mes-desde="{{ $t->mes_desde }}" data-mes-hasta="{{ $t->mes_hasta }}" @selected(old('id_turno', $mesa->id_turno) == $t->id_turno)>{{ $t->nombre_turno }}</option>
                            @endforeach
                        </select>
                        <button type="button" onclick="abrirModalTurnos()" title="Gestionar turnos de examen"
                                class="shrink-0 w-[46px] flex items-center justify-center rounded-xl bg-blue-100 text-[#0B3D91] hover:bg-[#0B3D91] hover:text-white transition-colors"><x-sg.icono nombre="plus" /></button>
                    </div>
                    <p class="sg-ayuda">Se sugiere solo al elegir la fecha del examen; podés cambiarlo a mano.</p>
                </div>
                <div>
                    <label class="sg-label">CUPO MÁXIMO (OPCIONAL)</label>
                    <input type="number" name="cupo_maximo" min="1" placeholder="Sin límite"
                           value="{{ old('cupo_maximo', $mesa->cupo_maximo) }}"
                           class="sg-input w-full">
                </div>
            </div>

            <label class="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 cursor-pointer">
                <input type="checkbox" name="extraordinaria" value="1" class="mt-0.5" @checked(old('extraordinaria', $mesa->extraordinaria))>
                <span class="text-sm text-slate-700">
                    <strong>Mesa extraordinaria</strong>
                    <span class="block text-xs text-slate-500">Solo pueden anotarse los alumnos con condición "Cursada completa" (ya terminaron de cursar y deben finales). Los que siguen cursando no la ven.</span>
                </span>
            </label>

            <div>
                <label class="sg-label">LLAMADO *</label>
                <div class="flex gap-2 w-full sm:w-64">
                    <select name="id_llamado" id="id_llamado" required class="sg-input min-w-0 flex-1">
                        <option value="">Seleccionar...</option>
                        @foreach ($llamados as $l)
                            <option value="{{ $l->id_llamado }}" @selected(old('id_llamado', $mesa->id_llamado) == $l->id_llamado)>{{ $l->nombre_llamado }}</option>
                        @endforeach
                    </select>
                    <button type="button" onclick="abrirModalLlamados()" title="Gestionar llamados"
                            class="shrink-0 w-[46px] flex items-center justify-center rounded-xl bg-blue-100 text-[#0B3D91] hover:bg-[#0B3D91] hover:text-white transition-colors"><x-sg.icono nombre="plus" /></button>
                </div>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <span class="sg-chip sg-chip--chico sg-chip--violeta"><x-sg.icono nombre="users" /></span>
                <p class="font-display font-bold text-sm text-slate-800">Tribunal examinador</p>
                <span class="h-px flex-1 bg-gradient-to-r from-slate-200 to-transparent"></span>
            </div>
            <div>
                <label class="sg-label">TRIBUNAL EXAMINADOR (PRESIDENTE / VOCALES / SUPLENTE)</label>
                <div class="grid sm:grid-cols-4 gap-3">
                    <select name="presidente_id" id="presidente_id" class="sg-input tribunal-select w-full">
                        <option value="">Presidente...</option>
                        @foreach ($profesores as $profesor)
                            <option value="{{ $profesor->id_profesor }}" @selected(old('presidente_id', $presidenteId) == $profesor->id_profesor)>{{ $profesor->apellido }}, {{ $profesor->nombre }}</option>
                        @endforeach
                    </select>
                    <select name="vocal1_id" id="vocal1_id" class="sg-input tribunal-select w-full">
                        <option value="">Vocal 1...</option>
                        @foreach ($profesores as $profesor)
                            <option value="{{ $profesor->id_profesor }}" @selected(old('vocal1_id', $vocal1Id) == $profesor->id_profesor)>{{ $profesor->apellido }}, {{ $profesor->nombre }}</option>
                        @endforeach
                    </select>
                    <select name="vocal2_id" id="vocal2_id" class="sg-input tribunal-select w-full">
                        <option value="">Vocal 2...</option>
                        @foreach ($profesores as $profesor)
                            <option value="{{ $profesor->id_profesor }}" @selected(old('vocal2_id', $vocal2Id) == $profesor->id_profesor)>{{ $profesor->apellido }}, {{ $profesor->nombre }}</option>
                        @endforeach
                    </select>
                    <select name="suplente_id" id="suplente_id" class="sg-input tribunal-select w-full">
                        <option value="">Suplente...</option>
                        @foreach ($profesores as $profesor)
                            <option value="{{ $profesor->id_profesor }}" @selected(old('suplente_id', $suplenteId) == $profesor->id_profesor)>{{ $profesor->apellido }}, {{ $profesor->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <p id="error-tribunal" class="hidden text-xs font-semibold text-red-500 mt-2">No se puede asignar el mismo docente en más de un rol del tribunal.</p>
            </div>

            <div class="flex justify-end gap-3 pt-5 border-t border-slate-100">
                <a href="{{ route('admin.mesas.index') }}" class="sg-btn sg-btn--borde">Cancelar</a>
                <button type="submit" class="sg-btn sg-btn--primario"><x-sg.icono nombre="check" /> Guardar cambios</button>
            </div>
        </form>
        </div>
    </div>

    <aside class="sg-card sg-revelar p-6 xl:sticky xl:top-24 bg-gradient-to-br from-blue-50 to-white">
        <span class="sg-chip sg-chip--marca sg-chip--grande mb-4"><x-sg.icono nombre="info" /></span>
        <h3 class="font-display font-bold text-slate-800 mb-3">Cómo armar la mesa</h3>
        <ol class="space-y-3 text-sm text-slate-600">
            <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-[#0B3D91] text-[11px] font-bold text-white">1</span> Elegí primero la carrera, y después la materia.</li>
            <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-[#0B3D91] text-[11px] font-bold text-white">2</span> El examen debe ser al menos una semana después de abrir la inscripción.</li>
            <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-[#0B3D91] text-[11px] font-bold text-white">3</span> El turno se sugiere solo según el mes del examen.</li>
            <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-[#0B3D91] text-[11px] font-bold text-white">4</span> Un mismo docente no puede ocupar dos roles del tribunal.</li>
        </ol>
    </aside>
    </div>

    @include('admin.mesas._modales-turnos-llamados')

    @php
        $materiasPorCarrera = $carreras->mapWithKeys(function ($carrera) {
            return [$carrera->id_carrera => $carrera->materias->map(function ($materia) {
                $anio = $materia->anioCursada ? ' (' . $materia->anioCursada->nombre_anio . ')' : '';

                return ['id' => $materia->id_materia, 'nombre' => $materia->nombre . $anio];
            })];
        });
    @endphp
    <script>
        // Materias agrupadas por carrera, para filtrar el select de materia
        // según la carrera elegida (una mesa es de una sola carrera).
        const materiasPorCarrera = @json($materiasPorCarrera);

        const selectCarreraFiltro = document.getElementById('id_carrera_filtro');
        const selectMateria = document.getElementById('id_materia');
        selectCarreraFiltro.addEventListener('change', function () {
            const materias = materiasPorCarrera[this.value] ?? [];

            selectMateria.innerHTML = '';
            selectMateria.disabled = materias.length === 0;

            if (materias.length === 0) {
                selectMateria.add(new Option('Esta carrera no tiene materias cargadas', ''));
                return;
            }

            materias.forEach(m => selectMateria.add(new Option(m.nombre, m.id)));
        });

        // Fecha mínima del examen: apertura de inscripción + 1 semana.
        const inputApertura = document.getElementById('fecha_inicio_inscripcion');
        const inputExamen = document.getElementById('fecha_examen');
        inputApertura.addEventListener('change', function () {
            if (!this.value) return;
            const minimo = new Date(this.value + 'T00:00:00');
            minimo.setDate(minimo.getDate() + 7);
            inputExamen._flatpickr.set('minDate', minimo);
        });

        // Sugerir turno de examen automáticamente según el mes de la fecha del examen.
        const selectTurno = document.getElementById('id_turno');
        inputExamen.addEventListener('change', function () {
            if (!this.value) return;
            const mes = parseInt(this.value.split('-')[1], 10);

            for (const opcion of selectTurno.options) {
                const desde = parseInt(opcion.dataset.mesDesde, 10);
                const hasta = parseInt(opcion.dataset.mesHasta, 10);
                if (!desde || !hasta) continue;

                const coincide = desde <= hasta
                    ? (mes >= desde && mes <= hasta)
                    : (mes >= desde || mes <= hasta);

                if (coincide) {
                    selectTurno.value = opcion.value;
                    break;
                }
            }
        });

        // Tribunal: no permitir el mismo docente en más de un rol.
        const selectsTribunal = document.querySelectorAll('.tribunal-select');
        const errorTribunal = document.getElementById('error-tribunal');
        function hayDuplicados() {
            const valores = Array.from(selectsTribunal).map(s => s.value).filter(v => v !== '');
            return new Set(valores).size !== valores.length;
        }
        function chequearTribunal() {
            const duplicado = hayDuplicados();
            errorTribunal.classList.toggle('hidden', !duplicado);
            selectsTribunal.forEach(s => s.classList.toggle('border-red-400', duplicado));
            return duplicado;
        }
        selectsTribunal.forEach(s => s.addEventListener('change', chequearTribunal));

        document.getElementById('form-mesa').addEventListener('submit', function (e) {
            if (chequearTribunal()) {
                e.preventDefault();
            }
        });
    </script>
@endsection
