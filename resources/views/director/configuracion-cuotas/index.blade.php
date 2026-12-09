@extends('layouts.director')

@section('titulo', 'Configuración de Cuotas')
@section('subtitulo', 'Monto, vencimiento e interés por mora aplicados automáticamente a todos los alumnos activos')

@section('contenido')
    <x-sg.encabezado titulo="Configuración de Cuotas" subtitulo="Al guardar, el sistema genera automáticamente la cuota de cada mes para todos los alumnos con inscripción activa en el año elegido." eyebrow="Finanzas" icono="settings" />

    <div class="sg-card sg-revelar overflow-hidden mb-8">
        <div class="relative bg-gradient-to-r from-[#082A66] via-[#0B3D91] to-[#1565C0] px-6 py-4 overflow-hidden">
            <span class="absolute -right-8 -top-10 h-28 w-28 rounded-full border-[10px] border-[#FFC107]/25"></span>
            <h2 class="relative text-white font-display font-bold flex items-center gap-3"><span class="grid h-9 w-9 place-items-center rounded-xl bg-white/15 text-[#FFD54F]"><x-sg.icono nombre="settings" class="h-5 w-5" /></span> Configurar cuota mensual</h2>
        </div>

        <div class="p-6">
            <form method="POST" action="{{ route('director.configuracion-cuotas.store') }}" id="form-configuracion-cuota" data-confirm="¿Guardar esta configuración?" data-confirm-tipo="guardar">
                @csrf
                <div class="grid sm:grid-cols-4 gap-4 mb-4">
                    <div>
                        <label class="sg-label">PERÍODO LECTIVO *</label>
                        <select name="id_anio_lectivo" id="select-anio-config" required class="sg-input w-full">
                            @foreach ($anios as $anio)
                                <option value="{{ $anio->id_anio_lectivo }}" @selected($anio->id_anio_lectivo === old('id_anio_lectivo', $anioActivoId))>{{ $anio->anio }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="sg-label">CARRERA *</label>
                        <select name="id_carrera" id="select-carrera-config" required class="sg-input w-full">
                            @foreach ($carreras as $carrera)
                                <option value="{{ $carrera->id_carrera }}" @selected((int) $carrera->id_carrera === (int) old('id_carrera'))>{{ $carrera->nombre_carrera }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div id="campo-turno-config" class="hidden">
                        <label class="sg-label">TURNO</label>
                        <select name="id_turno_cursada" id="select-turno-config" class="sg-input w-full">
                            <option value="">Todos (precio general)</option>
                            @foreach ($turnos as $turno)
                                <option value="{{ $turno->id_turno_cursada }}" @selected((int) $turno->id_turno_cursada === (int) old('id_turno_cursada'))>{{ $turno->nombre_turno }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs text-slate-400 mt-1">Dejalo en "Todos" salvo que ESE turno cueste distinto.</p>
                    </div>
                    <div>
                        <label class="sg-label">DÍA DE VENCIMIENTO (1-31) *</label>
                        <input type="text" inputmode="numeric" data-solo="numeros" data-max-len="2" data-max-valor="31" name="dia_vencimiento" id="input-dia-vencimiento" value="10" required class="sg-input w-full">
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-4 mb-1">
                    <div>
                        <label class="sg-label">COBRAR CUOTAS DESDE *</label>
                        <select name="mes_desde" id="input-mes-desde" required class="sg-input w-full">
                            @foreach ($meses as $mes)
                                <option value="{{ $mes->id_mes }}" @selected((int) $mes->id_mes === 3)>{{ $mes->nombre_mes }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="sg-label">HASTA *</label>
                        <select name="mes_hasta" id="input-mes-hasta" required class="sg-input w-full">
                            @foreach ($meses as $mes)
                                <option value="{{ $mes->id_mes }}" @selected((int) $mes->id_mes === 12)>{{ $mes->nombre_mes }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <p class="text-xs text-slate-400 mb-4">Todos los alumnos deben la cuota de cada mes de este período, sin importar el día en que se los cargó en el sistema.</p>

                <div class="grid sm:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="sg-label">MONTO DE LA CUOTA MENSUAL *</label>
                        <div class="flex items-center gap-1">
                            <span class="text-slate-400 text-sm">$</span>
                            <input data-miles data-max-valor="1000000" name="monto_mensual" id="input-monto-mensual" required placeholder="Ej: 100.000" class="sg-input w-full">
                        </div>
                        <p class="text-xs text-slate-400 mt-1">Valor desde el primer mes del período. Los aumentos se cargan más abajo.</p>
                    </div>
                    <div>
                        <label class="sg-label !text-amber-600">INTERÉS POR MORA (%) *</label>
                        <div class="flex items-center gap-1">
                            <input type="number" step="0.01" min="0" max="100" name="porcentaje_interes_mora" id="input-interes-mora" value="0" required class="sg-input w-full border-amber-200">
                            <span class="text-slate-400 text-sm">%</span>
                        </div>
                        <p class="text-xs text-slate-400 mt-1">Se suma una sola vez apenas la cuota vence sin pagar. Si lo cambiás, se recalcula en todas las cuotas vencidas impagas.</p>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="sg-label">CONCEPTO</label>
                    <input type="text" name="concepto" data-solo="letras" data-max-len="80" maxlength="80" id="input-concepto" placeholder="Cuota mensual" class="sg-input w-full sm:w-1/2">
                </div>

                <p class="sg-aviso sg-aviso--info text-xs mb-4">
                    Al guardar, se genera automáticamente la cuota de cada mes (del período elegido arriba) para los alumnos con inscripción activa en la carrera y el período elegidos. Cada carrera tiene su propio monto. No se duplican cuotas que ya existan, y las que todavía no se pagaron (también las de meses anteriores) pasan al monto nuevo; las ya pagadas no se tocan.
                </p>

                <div class="flex justify-end">
                    <button type="submit" class="sg-btn sg-btn--azul"><x-sg.icono nombre="check-circle" /> Guardar y generar cuotas</button>
                </div>
            </form>
        </div>
    </div>

    <div class="sg-card sg-revelar overflow-hidden mb-8">
        <div class="sg-card__head">
            <div class="sg-card__titulo">
                <span class="sg-chip sg-chip--chico sg-chip--verde"><x-sg.icono nombre="chart" /></span>
                <div><h3>Aumentos de cuota</h3><p>Desde el mes elegido en adelante, la cuota pasa al monto nuevo</p></div>
            </div>
        </div>
        <div class="p-6">
            <form method="POST" action="{{ route('director.configuracion-cuotas.aumentos.store') }}" class="grid sm:grid-cols-6 gap-4 items-end">
                @csrf
                <div>
                    <label class="sg-label">PERÍODO LECTIVO *</label>
                    <select name="aumento_id_anio_lectivo" id="select-anio-aumento" required class="sg-input w-full">
                        @foreach ($anios as $anio)
                            <option value="{{ $anio->id_anio_lectivo }}" @selected((int) $anio->id_anio_lectivo === (int) old('aumento_id_anio_lectivo', $anioActivoId))>{{ $anio->anio }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                        <label class="sg-label">CARRERA *</label>
                        <select name="aumento_id_carrera" id="select-carrera-aumento" required class="sg-input w-full">
                            @foreach ($carreras as $carrera)
                                <option value="{{ $carrera->id_carrera }}" @selected((int) $carrera->id_carrera === (int) old('aumento_id_carrera'))>{{ $carrera->nombre_carrera }}</option>
                            @endforeach
                        </select>
                    </div>
                <div id="campo-turno-aumento" class="hidden">
                    <label class="sg-label">TURNO</label>
                    <select name="aumento_id_turno" id="select-turno-aumento" class="sg-input w-full">
                        <option value="">Todos (general)</option>
                        @foreach ($turnos as $turno)
                            <option value="{{ $turno->id_turno_cursada }}" @selected((int) $turno->id_turno_cursada === (int) old('aumento_id_turno'))>{{ $turno->nombre_turno }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="sg-label">A PARTIR DE *</label>
                    <select name="aumento_mes_desde" required class="sg-input w-full">
                        @foreach ($meses as $mes)
                            <option value="{{ $mes->id_mes }}" @selected((int) $mes->id_mes === (int) old('aumento_mes_desde', now()->month))>{{ $mes->nombre_mes }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="sg-label">MONTO NUEVO *</label>
                    <div class="flex items-center gap-1">
                        <span class="text-slate-400 text-sm">$</span>
                        <input data-miles data-max-valor="1000000" name="aumento_monto" value="{{ old('aumento_monto') }}" required placeholder="Ej: 120.000" class="sg-input w-full">
                    </div>
                </div>
                <div class="flex sm:justify-end">
                    <button type="submit" class="sg-btn sg-btn--azul"><x-sg.icono nombre="check-circle" /> Cargar aumento</button>
                </div>
            </form>

            <p class="sg-aviso sg-aviso--info text-xs mt-4">
                El aumento rige desde el mes elegido en adelante: si la cuota subió en agosto, de marzo a julio se cobran al precio anterior (aunque se paguen después) y de agosto en adelante al precio nuevo. La mora se calcula sobre el monto de cada mes. Las cuotas ya pagadas no se tocan.
            </p>

            <div class="overflow-x-auto mt-4">
                <table class="sg-tabla">
                    <thead>
                        <tr>
                            <th>Año lectivo</th>
                            <th>Carrera</th>
                            <th>Turno</th>
                            <th>Desde</th>
                            <th>Monto</th>
                            <th style="text-align:center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="sg-filas">
                        @php $hayAumentos = false; @endphp
                        @foreach ($configuraciones->sortByDesc(fn ($c) => $c->anioLectivo->anio) as $configuracion)
                            @foreach ($configuracion->aumentos as $aumento)
                                @php $hayAumentos = true; $nombreMesAumento = $meses->firstWhere('id_mes', $aumento->mes_desde)?->nombre_mes; @endphp
                                <tr>
                                    <td class="font-semibold text-slate-700">{{ $configuracion->anioLectivo->anio }}</td>
                                    <td class="text-slate-500">{{ $configuracion->carrera?->nombre_carrera }}</td>
                                    <td class="text-slate-500">{{ $configuracion->turnoCursada?->nombre_turno ?? 'General' }}</td>
                                    <td class="text-slate-500">{{ $nombreMesAumento }}</td>
                                    <td class="font-display font-bold text-[#0B3D91]">$ {{ number_format($aumento->monto, 0, ',', '.') }}</td>
                                    <td><div class="flex justify-center gap-1">
                                        {{-- Lápiz: muestra/oculta la fila de edición de abajo --}}
                                        <button type="button" onclick="document.getElementById('editar-aumento-{{ $aumento->id_aumento_cuota }}').classList.toggle('hidden')"
                                                class="h-8 w-8 inline-grid place-items-center rounded-lg text-slate-400 hover:bg-blue-50 hover:text-[#0B3D91] transition-colors" title="Editar aumento"><x-sg.icono nombre="pencil" class="h-4 w-4" /></button>
                                        <form method="POST" action="{{ route('director.configuracion-cuotas.aumentos.destroy', $aumento) }}" class="inline"
                                              data-confirm="¿Eliminar el aumento desde {{ $nombreMesAumento }}? Las cuotas impagas vuelven al precio anterior.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="h-8 w-8 inline-grid place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600 transition-colors" title="Eliminar aumento"><x-sg.icono nombre="trash" class="h-4 w-4" /></button>
                                        </form>
                                    </div></td>
                                </tr>
                                {{-- Fila de edición (oculta hasta tocar el lápiz) --}}
                                <tr id="editar-aumento-{{ $aumento->id_aumento_cuota }}" class="hidden bg-slate-50">
                                    <td colspan="6">
                                        <form method="POST" action="{{ route('director.configuracion-cuotas.aumentos.update', $aumento) }}" class="flex flex-wrap items-end gap-3">
                                            @csrf
                                            @method('PUT')
                                            <div>
                                                <label class="sg-label">A PARTIR DE</label>
                                                <select name="aumento_mes_desde" class="sg-input">
                                                    @foreach ($meses as $mes)
                                                        <option value="{{ $mes->id_mes }}" @selected((int) $mes->id_mes === $aumento->mes_desde)>{{ $mes->nombre_mes }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div>
                                                <label class="sg-label">MONTO</label>
                                                <input data-miles data-max-valor="1000000" name="aumento_monto" value="{{ (float) $aumento->monto }}" required class="sg-input">
                                            </div>
                                            <button type="submit" class="sg-btn sg-btn--azul"><x-sg.icono nombre="check" /> Guardar</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                        @unless ($hayAumentos)
                            <tr><td colspan="6"><x-sg.vacio icono="chart">Todavía no se cargó ningún aumento.</x-sg.vacio></td></tr>
                        @endunless
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="sg-card sg-revelar overflow-hidden">
        <div class="sg-card__head">
            <div class="sg-card__titulo">
                <span class="sg-chip sg-chip--chico sg-chip--verde"><x-sg.icono nombre="chart" /></span>
                <div><h3>Configuraciones guardadas</h3><p>Una por período lectivo y carrera</p></div>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="sg-tabla">
                <thead>
                    <tr>
                        <th>Año lectivo</th>
                        <th>Carrera</th>
                        <th>Turno</th>
                        <th>Monto mensual</th>
                        <th>Período</th>
                        <th>Día de vencimiento</th>
                        <th>Interés por mora</th>
                        <th>Concepto</th>
                        <th style="text-align:center">Acciones</th>
                    </tr>
                </thead>
                <tbody class="sg-filas">
                    @forelse ($configuraciones->sortBy(fn ($c) => [-$c->anioLectivo->anio, $c->carrera?->nombre_carrera, $c->id_turno_cursada ?? 0]) as $configuracion)
                        <tr>
                            <td class="font-semibold text-slate-700">{{ $configuracion->anioLectivo->anio }}</td>
                            <td class="text-slate-500">{{ $configuracion->carrera?->nombre_carrera }}</td>
                            <td class="text-slate-500">
                                @if ($configuracion->turnoCursada)
                                    <span class="sg-badge sg-badge--azul sg-badge--sin-punto">{{ $configuracion->turnoCursada->nombre_turno }}</span>
                                @else
                                    General
                                @endif
                            </td>
                            <td class="font-display font-bold text-[#0B3D91]">
                                $ {{ number_format($configuracion->monto_mensual, 0, ',', '.') }}
                                @if ($configuracion->aumentos->isNotEmpty())
                                    <span class="block text-xs font-normal text-slate-500">Vigente hoy: $ {{ number_format($configuracion->montoVigente(), 0, ',', '.') }}</span>
                                @endif
                            </td>
                            <td class="text-slate-500">{{ $meses->firstWhere('id_mes', $configuracion->mes_desde)?->nombre_mes }} a {{ $meses->firstWhere('id_mes', $configuracion->mes_hasta)?->nombre_mes }}</td>
                            <td class="text-slate-500">Día {{ $configuracion->dia_vencimiento }}</td>
                            <td><span class="sg-badge sg-badge--amarillo sg-badge--sin-punto">{{ rtrim(rtrim($configuracion->porcentaje_interes_mora, '0'), '.') }}%</span></td>
                            <td class="text-slate-500">
                                @if ($configuracion->concepto)
                                    {{-- Solo el ojito: al tocarlo se ve el concepto completo --}}
                                    <div class="flex items-center">
                                        <button type="button" data-ver-concepto="{{ $configuracion->concepto }}"
                                                class="h-8 w-8 shrink-0 inline-grid place-items-center rounded-lg text-slate-400 hover:bg-blue-50 hover:text-[#0B3D91] transition-colors" title="Ver concepto"><x-sg.icono nombre="eye" class="h-4 w-4" /></button>
                                    </div>
                                @else
                                    —
                                @endif
                            </td>
                            <td><div class="flex justify-center gap-1">
                                {{-- Lápiz: carga esta configuración en el formulario de arriba para modificarla --}}
                                <button type="button" data-editar-config="{{ $configuracion->id_anio_lectivo }}-{{ $configuracion->id_carrera }}-{{ $configuracion->id_turno_cursada }}"
                                        class="h-8 w-8 inline-grid place-items-center rounded-lg text-slate-400 hover:bg-blue-50 hover:text-[#0B3D91] transition-colors" title="Editar configuración"><x-sg.icono nombre="pencil" class="h-4 w-4" /></button>
                                <form method="POST" action="{{ route('director.configuracion-cuotas.destroy', $configuracion) }}" class="inline"
                                      data-confirm="¿Eliminar la configuración {{ $configuracion->turnoCursada ? 'del turno ' . $configuracion->turnoCursada->nombre_turno . ' de ' : 'general de' }} {{ $configuracion->carrera?->nombre_carrera }} {{ $configuracion->anioLectivo->anio }}? Se borran sus aumentos y las cuotas impagas que le correspondían. Si alguna ya se pagó, no se puede eliminar.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="h-8 w-8 inline-grid place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600 transition-colors" title="Eliminar configuración"><x-sg.icono nombre="trash" class="h-4 w-4" /></button>
                                </form>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-sg.vacio icono="settings">Todavía no se configuró ninguna cuota.</x-sg.vacio></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Ventanita para leer el concepto completo --}}
    <div id="modal-concepto" class="hidden fixed inset-0 z-[100] items-center justify-center bg-[#04153A]/50 p-4 backdrop-blur-sm">
        <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl">
            <h3 class="font-display text-lg font-bold text-slate-800 mb-2">Concepto</h3>
            <p id="modal-concepto-texto" class="text-sm text-slate-600 break-words rounded-2xl bg-slate-50 p-4"></p>
            <div class="flex justify-end mt-4">
                <button type="button" data-cerrar-concepto class="sg-btn sg-btn--borde">Cerrar</button>
            </div>
        </div>
    </div>

    @php
        $configuracionesJs = $configuraciones->mapWithKeys(fn ($c, $clave) => [$clave => [
            'monto_mensual' => (float) $c->monto_mensual,
            'mes_desde' => $c->mes_desde,
            'mes_hasta' => $c->mes_hasta,
            'dia_vencimiento' => $c->dia_vencimiento,
            'porcentaje_interes_mora' => (float) $c->porcentaje_interes_mora,
            'concepto' => $c->concepto,
        ]]);
    @endphp

    <script>
        (function () {
            const configuraciones = @json($configuracionesJs);
            const turnosPorCarrera = @json($turnosPorCarrera);
            const selectAnio = document.getElementById('select-anio-config');
            const selectCarrera = document.getElementById('select-carrera-config');
            const selectTurno = document.getElementById('select-turno-config');
            const montoInput = document.getElementById('input-monto-mensual');
            const diaInput = document.getElementById('input-dia-vencimiento');
            const interesInput = document.getElementById('input-interes-mora');

            // Solo deja elegir los turnos que esa carrera realmente dicta, y el campo
            // directamente se esconde si esa carrera tiene un solo turno (o ninguno):
            // ahí no tiene sentido elegir, siempre es el precio general.
            function filtrarTurnosDeLaCarrera(selectCarreraEl, selectTurnoEl, campoTurnoEl) {
                const turnosDeEstaCarrera = (turnosPorCarrera[selectCarreraEl.value] || []).map(String);
                [...selectTurnoEl.options].slice(1).forEach((o) => { o.hidden = ! turnosDeEstaCarrera.includes(o.value); });
                if (selectTurnoEl.selectedOptions[0]?.hidden) selectTurnoEl.value = '';

                const mostrar = turnosDeEstaCarrera.length > 1;
                campoTurnoEl.classList.toggle('hidden', ! mostrar);
                if (! mostrar) selectTurnoEl.value = '';
            }

            function precargarConfiguracion() {
                // Clave "año-carrera-turno" (turno vacío = general): cada combinación tiene su propia configuración.
                const config = configuraciones[selectAnio.value + '-' + selectCarrera.value + '-' + selectTurno.value];
                if (! config) return;
                sgMiles(montoInput, config.monto_mensual);
                document.getElementById('input-mes-desde').value = config.mes_desde;
                document.getElementById('input-mes-hasta').value = config.mes_hasta;
                diaInput.value = config.dia_vencimiento;
                interesInput.value = config.porcentaje_interes_mora;
                document.getElementById('input-concepto').value = config.concepto ?? '';
            }

            const campoTurnoConfig = document.getElementById('campo-turno-config');

            // Lápiz: elige ese año, carrera y turno arriba, carga sus datos y sube al formulario.
            document.querySelectorAll('[data-editar-config]').forEach(boton => boton.addEventListener('click', () => {
                const [anio, carrera, turno] = boton.dataset.editarConfig.split('-');
                selectAnio.value = anio;
                selectCarrera.value = carrera;
                filtrarTurnosDeLaCarrera(selectCarrera, selectTurno, campoTurnoConfig);
                selectTurno.value = turno === 'null' ? '' : turno;
                precargarConfiguracion();
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
                montoInput.focus({ preventScroll: true });
            }));

            selectCarrera.addEventListener('change', () => filtrarTurnosDeLaCarrera(selectCarrera, selectTurno, campoTurnoConfig));
            selectTurno.addEventListener('change', precargarConfiguracion);
            filtrarTurnosDeLaCarrera(selectCarrera, selectTurno, campoTurnoConfig);

            // Mismo filtro (y escondido si corresponde) en el formulario de Aumentos.
            const selectCarreraAumento = document.getElementById('select-carrera-aumento');
            const selectTurnoAumento = document.getElementById('select-turno-aumento');
            const campoTurnoAumento = document.getElementById('campo-turno-aumento');
            selectCarreraAumento.addEventListener('change', () => filtrarTurnosDeLaCarrera(selectCarreraAumento, selectTurnoAumento, campoTurnoAumento));
            filtrarTurnosDeLaCarrera(selectCarreraAumento, selectTurnoAumento, campoTurnoAumento);

            // Ojito: muestra el concepto completo.
            const modalConcepto = document.getElementById('modal-concepto');
            const cerrarConcepto = () => { modalConcepto.classList.add('hidden'); modalConcepto.classList.remove('flex'); };
            document.querySelectorAll('[data-ver-concepto]').forEach(boton => boton.addEventListener('click', () => {
                document.getElementById('modal-concepto-texto').textContent = boton.dataset.verConcepto;
                modalConcepto.classList.remove('hidden');
                modalConcepto.classList.add('flex');
            }));
            modalConcepto.addEventListener('click', e => { if (e.target === modalConcepto || e.target.closest('[data-cerrar-concepto]')) cerrarConcepto(); });

            // Antes de guardar: ventanita "¿Estás seguro?" con todos los datos que se van a guardar.
            const form = document.getElementById('form-configuracion-cuota');
            const texto = id => document.getElementById(id).selectedOptions[0]?.textContent.trim() ?? '';
            form.addEventListener('submit', function () {
                const monto = Number(montoInput._sgOculto.value || 0).toLocaleString('es-AR', { maximumFractionDigits: 2 });
                const concepto = form.elements.concepto.value.trim() || 'Cuota mensual';
                const turnoElegido = texto('select-turno-config') || 'Todos (precio general)';
                form.dataset.confirm = '¿Guardar esta configuración de cuotas con estos datos?\n\n'
                    + `Período lectivo: ${texto('select-anio-config')}\n`
                    + `Carrera: ${texto('select-carrera-config')}\n`
                    + `Turno: ${turnoElegido}\n`
                    + `Cuotas: de ${texto('input-mes-desde')} a ${texto('input-mes-hasta')}\n`
                    + `Vencimiento: día ${diaInput.value} de cada mes\n`
                    + `Monto de la cuota mensual: $ ${monto}\n`
                    + `Interés por mora: ${interesInput.value || 0} %\n`
                    + `Concepto: ${concepto}\n\n`
                    + 'Se generan las cuotas de los alumnos activos y las impagas pasan a este monto.';
            });

            selectAnio.addEventListener('change', precargarConfiguracion);
            selectCarrera.addEventListener('change', precargarConfiguracion);
            precargarConfiguracion();
        })();
    </script>
@endsection
