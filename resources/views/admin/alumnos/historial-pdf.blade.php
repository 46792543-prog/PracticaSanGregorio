<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Historial académico — {{ $alumno->apellido }}, {{ $alumno->nombre }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; }
        .header { display: table; width: 100%; border-bottom: 2px solid #1e293b; padding-bottom: 10px; margin-bottom: 14px; }
        .header .logo { display: table-cell; width: 40px; }
        .header .logo span { display: inline-block; width: 32px; height: 32px; line-height: 32px; text-align: center; border-radius: 50%; background: #0B3D91; color: #fff; font-weight: bold; font-size: 10px; }
        .header .info { display: table-cell; vertical-align: middle; padding-left: 8px; }
        .header .info p { margin: 0; }
        .header .info .institucion { font-weight: bold; font-size: 13px; }
        .header .info .direccion { color: #64748b; font-size: 9px; }

        h1 { text-align: center; font-size: 14px; margin: 14px 0 10px; text-transform: uppercase; }

        table.datos { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 10px; }
        table.datos td { padding: 2px 4px; }
        table.datos td.etiqueta { color: #64748b; width: 160px; }
        table.datos td.valor { font-weight: bold; }

        table.historial { width: 100%; border-collapse: collapse; margin: 10px 0; font-size: 9.5px; }
        table.historial th, table.historial td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: center; }
        table.historial th { background: #f8fafc; }
        table.historial td.materia { text-align: left; }

        .totales { text-align: right; font-size: 10px; margin-top: 10px; }
        .totales span { margin-left: 14px; }

        .pie { text-align: center; font-size: 8px; color: #94a3b8; margin-top: 30px; }
    </style>
</head>
@php $configuracionInstitucion = \App\Models\ConfiguracionInstitucion::first(); @endphp
<body>
    <div class="header">
        <div class="logo">
            @if ($configuracionInstitucion?->logo_base64)
                <img src="{{ $configuracionInstitucion->logo_base64 }}" alt="" style="width:32px;height:32px;border-radius:50%;object-fit:cover;">
            @else
                <span>ISG</span>
            @endif
        </div>
        <div class="info">
            <p class="institucion">Instituto Superior San Gregorio</p>
            <p class="direccion">San Pedro de Jujuy — Pedro Goyena 33 — Tel. 03888-480686</p>
        </div>
    </div>

    <h1>Historial académico</h1>

    <table class="datos">
        <tr>
            <td class="etiqueta">Alumno</td>
            <td class="valor">{{ $alumno->apellido }}, {{ $alumno->nombre }}</td>
            <td class="etiqueta">DNI</td>
            <td class="valor">{{ $alumno->dni }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Carrera</td>
            <td class="valor">{{ $inscripcion?->carrera?->nombre_carrera ?? '—' }}</td>
            <td class="etiqueta">Resolución del plan de estudios</td>
            <td class="valor">{{ $inscripcion?->carrera?->resolucion_ministerial ?? '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta">Año de ingreso a la carrera</td>
            <td class="valor">{{ $anioIngreso ?? '—' }}</td>
            <td class="etiqueta">Fecha de emisión</td>
            <td class="valor">{{ \App\Support\FechaEsp::corta(now()) }}</td>
        </tr>
    </table>

    <table class="historial">
        <thead>
            <tr>
                <th>Materia</th>
                <th>Año</th>
                <th>Condición</th>
                <th>Nota</th>
                <th>En letras</th>
                <th>Fecha</th>
                <th>Libro</th>
                <th>Folio</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($historial as $h)
                @php
                    $condicionNombre = $h->condicion->nombre_condicion ?? '—';
                    $aprobada = \App\Models\CondicionAlumno::esAprobada($condicionNombre);
                    $acta = $actasPorMateria->get($h->id_materia);
                @endphp
                <tr>
                    <td class="materia">{{ $h->materia->nombre }}</td>
                    <td>{{ $h->materia->anioCursada->nombre_anio ?? '—' }}</td>
                    <td>{{ $h->regularidad_vencida ? 'Venció' : \App\Models\CondicionAlumno::etiqueta($condicionNombre) }}</td>
                    <td>{{ $h->nota_cursada ?? '—' }}</td>
                    <td>{{ $h->nota_cursada !== null ? \App\Support\NumeroEsp::letras($h->nota_cursada) : '—' }}</td>
                    <td>{{ $aprobada && $h->fecha_ultima_modificacion ? \App\Support\FechaEsp::corta($h->fecha_ultima_modificacion) : '—' }}</td>
                    <td>{{ $acta?->acta->libro ?? '—' }}</td>
                    <td>{{ $acta?->acta->folio ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8">Sin historial académico cargado.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($historial->isNotEmpty())
        <div class="totales">
            <span>MATERIAS DEL PLAN: <strong>{{ $totalMateriasPlan }}</strong></span>
            <span>APROBADAS: <strong>{{ $materiasAprobadasTotal }}</strong></span>
            <span>AVANCE: <strong>{{ $porcentajeAvance }}%</strong></span>
        </div>
    @endif

    <p class="pie">Documento generado por el sistema de gestión del Instituto Superior San Gregorio el {{ \App\Support\FechaEsp::corta(now()) }}.</p>
</body>
</html>
