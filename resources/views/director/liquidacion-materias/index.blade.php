@extends('layouts.director')

@section('titulo', 'Liquidación por materia')
@section('subtitulo', 'Cuánto cobra cada docente, según las materias que dicta')

@section('contenido')
    <x-sg.encabezado titulo="Liquidación por materia" subtitulo="Cada docente cobra la suma del precio mensual de cada materia que tiene designada — el precio de cada materia se configura en Carreras → Materias." eyebrow="Finanzas" icono="clock" />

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
                @if ($liquidacion->isNotEmpty())
                    <tfoot>
                        <tr class="bg-slate-50 font-bold">
                            <td>Total del mes</td>
                            <td class="text-center">{{ $liquidacion->sum(fn ($f) => $f['detalle']->count()) }}</td>
                            <td class="!text-right font-display text-[#0B3D91]">$ {{ number_format($liquidacion->sum('total'), 0, ',', '.') }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
@endsection
