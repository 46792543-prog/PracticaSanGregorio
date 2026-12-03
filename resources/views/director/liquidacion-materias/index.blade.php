@extends('layouts.director')

@section('titulo', 'Liquidación por materia')
@section('subtitulo', 'Cuánto cobra cada docente, según las materias que dicta')

@section('contenido')
    <x-sg.encabezado titulo="Liquidación por materia" subtitulo="Cada docente cobra la suma del precio mensual de cada materia que tiene designada — el precio de cada materia se carga acá abajo." eyebrow="Finanzas" icono="clock" />

    @if (session('status'))
        <div class="sg-badge sg-badge--verde mb-4">{{ session('status') }}</div>
    @endif

    <div class="sg-card sg-revelar overflow-hidden mb-6">
        <div class="sg-card__head flex flex-wrap items-center justify-between gap-3 cursor-pointer" onclick="document.getElementById('panel-precios').classList.toggle('hidden')">
            <div class="sg-card__titulo">
                <span class="sg-chip sg-chip--chico sg-chip--azul"><x-sg.icono nombre="cash" /></span>
                <div><h3>Precio de las materias</h3><p>Tocá para abrir y cargar el precio mensual de todas, de una</p></div>
            </div>
        </div>
        <div id="panel-precios" class="hidden">
            @if ($materiasPorCarrera->isNotEmpty())
                <div class="px-6 pt-4 flex items-center gap-2">
                    <label for="selector-carrera-precios" class="sg-label !mb-0">Carrera</label>
                    <select id="selector-carrera-precios" class="sg-input !w-auto" onchange="sgMostrarCarreraPrecios(this.value)">
                        @foreach ($materiasPorCarrera as $nombreCarrera => $materias)
                            <option value="{{ $nombreCarrera }}">{{ $nombreCarrera }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="px-6 pt-3 pb-1 flex flex-wrap items-end gap-2 bg-slate-50/60 mx-6 mt-3 rounded-xl p-3">
                    <div>
                        <label for="precio-masivo" class="sg-label !mb-0">¿El mismo precio para varias materias?</label>
                        <div class="flex items-center gap-1 mt-1">
                            <span class="text-slate-400">$</span>
                            <input type="text" inputmode="decimal" id="precio-masivo" placeholder="Ej: 50.000" class="sg-input !w-36" oninput="this.value = sgFormatearMiles(this.value)">
                        </div>
                    </div>
                    <button type="button" class="sg-btn sg-btn--borde !py-2 !px-3 text-xs" onclick="sgAplicarPrecioMasivo(false)">Aplicar a esta carrera</button>
                    <button type="button" class="sg-btn sg-btn--borde !py-2 !px-3 text-xs" onclick="sgAplicarPrecioMasivo(true)">Aplicar a todas las carreras</button>
                </div>
            @endif
            <form method="POST" action="{{ route('director.liquidacion-materias.precios') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="periodo" value="{{ $periodo->format('Y-m') }}">
                <div class="overflow-x-auto">
                    <table class="sg-tabla">
                        <thead>
                            <tr>
                                <th>Materia</th>
                                <th style="text-align:right">Precio por mes</th>
                            </tr>
                        </thead>
                        @forelse ($materiasPorCarrera as $nombreCarrera => $materias)
                            <tbody class="sg-filas tbody-carrera-precios" data-carrera="{{ $nombreCarrera }}" @if (!$loop->first) style="display:none" @endif>
                                @foreach ($materias as $materia)
                                    <tr>
                                        <td>{{ $materia->nombreMateria->nombre ?? '—' }}</td>
                                        <td class="!text-right">
                                            <div class="flex items-center justify-end gap-1">
                                                <span class="text-slate-400">$</span>
                                                <input data-miles data-max-valor="10000000" name="precios[{{ $materia->id_materia }}]" value="{{ $materia->precio_mensual !== null ? (float) $materia->precio_mensual : '' }}" placeholder="Sin cargar" class="sg-input !w-36 text-right">
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @empty
                            <tbody class="sg-filas">
                                <tr><td colspan="2"><x-sg.vacio icono="cash">No hay materias activas.</x-sg.vacio></td></tr>
                            </tbody>
                        @endforelse
                    </table>
                </div>
                @if ($materiasPorCarrera->isNotEmpty())
                    <div class="sg-card__foot flex justify-end">
                        <button type="submit" class="sg-btn sg-btn--primario">Guardar todos los precios</button>
                    </div>
                @endif
            </form>
        </div>
    </div>
    <script>
        function sgMostrarCarreraPrecios(carrera) {
            document.querySelectorAll('.tbody-carrera-precios').forEach(function (tbody) {
                tbody.style.display = tbody.dataset.carrera === carrera ? '' : 'none';
            });
        }

        // Carga rápida: aplica un mismo precio a todas las materias de la carrera visible, o a todas las carreras.
        function sgAplicarPrecioMasivo(todasLasCarreras) {
            var origen = document.getElementById('precio-masivo');
            if (!origen.value) { origen.focus(); return; }
            var valor = Number(origen.value.replace(/\./g, '').replace(',', '.'));

            var carreraVisible = document.getElementById('selector-carrera-precios').value;
            var tbodies = todasLasCarreras
                ? document.querySelectorAll('.tbody-carrera-precios')
                : document.querySelectorAll('.tbody-carrera-precios[data-carrera="' + CSS.escape(carreraVisible) + '"]');

            tbodies.forEach(function (tbody) {
                tbody.querySelectorAll('input[data-miles]').forEach(function (el) { sgMiles(el, valor); });
            });
        }
    </script>

    <div class="sg-card sg-revelar overflow-hidden">
        <div class="sg-card__head flex flex-wrap items-center justify-between gap-3">
            <div class="sg-card__titulo">
                <span class="sg-chip sg-chip--chico sg-chip--verde"><x-sg.icono nombre="chart" /></span>
                <div><h3>Liquidación de <span class="capitalize">{{ $periodo->translatedFormat('F Y') }}</span></h3><p>Según las designaciones vigentes en el mes</p></div>
            </div>
            <form method="GET" class="flex items-end gap-2">
                <input type="month" name="periodo" value="{{ $periodo->format('Y-m') }}" required onchange="this.form.submit()" class="sg-input">
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="sg-tabla">
                <thead>
                    <tr>
                        <th>Docente</th>
                        <th style="text-align:center">Materias</th>
                        <th style="text-align:right">Total a cobrar</th>
                        <th style="text-align:center">Pago</th>
                    </tr>
                </thead>
                <tbody class="sg-filas">
                    @forelse ($liquidacion as $fila)
                        @php
                            $profesor = $fila['profesor'];
                            $pago = $pagos[$profesor->id_profesor] ?? null;
                        @endphp
                        <tr class="cursor-pointer" onclick="document.getElementById('detalle-{{ $profesor->id_profesor }}').classList.toggle('hidden')" title="Ver detalle por materia">
                            <td>
                                <p class="font-semibold text-slate-700">{{ $profesor->apellido }}, {{ $profesor->nombre }}</p>
                                <p class="text-xs text-slate-400">tocá para ver el detalle</p>
                            </td>
                            <td class="text-center text-slate-600">{{ $fila['detalle']->count() }}</td>
                            <td class="!text-right whitespace-nowrap">
                                @if ($fila['materias_sin_precio']->isNotEmpty())
                                    <span class="sg-badge sg-badge--amarillo" title="Falta cargar el precio de la materia">Falta precio: {{ $fila['materias_sin_precio']->join(', ') }}</span>
                                @else
                                    <span class="font-display font-bold text-slate-800">$ {{ number_format($fila['total'], 0, ',', '.') }}</span>
                                @endif
                            </td>
                            <td class="text-center" onclick="event.stopPropagation()">
                                @if ($pago)
                                    <span class="sg-badge sg-badge--verde">{{ $pago->estadoPago->nombre_estado }}</span>
                                @else
                                    <a href="{{ route('director.pagos-docentes.index', ['nuevo' => $profesor->id_profesor, 'periodo_nuevo' => $periodo->format('Y-m')]) }}" class="sg-btn sg-btn--borde !py-1 !px-3 text-xs">Registrar pago</a>
                                @endif
                            </td>
                        </tr>
                        {{-- Detalle por materia (oculto hasta tocar la fila) --}}
                        <tr id="detalle-{{ $profesor->id_profesor }}" class="hidden bg-slate-50">
                            <td colspan="4">
                                <table class="w-full text-sm">
                                    <thead class="text-[11px] uppercase tracking-wider text-slate-400">
                                        <tr><th class="text-left py-1">Materia</th><th class="text-left">Tipo</th><th class="text-right">Precio/mes</th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($fila['detalle'] as $d)
                                            <tr class="border-t border-slate-200">
                                                <td class="py-1.5"><span class="font-semibold text-slate-700">{{ $d['materia'] }}</span> <span class="text-xs text-slate-400">{{ $d['carrera'] }}</span></td>
                                                <td>{{ $d['tipo'] }}</td>
                                                <td class="text-right font-semibold">{{ $d['precio'] !== null ? '$ ' . number_format($d['precio'], 0, ',', '.') : '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-sg.vacio icono="clock">Ningún docente tiene materias designadas en este mes.</x-sg.vacio></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
