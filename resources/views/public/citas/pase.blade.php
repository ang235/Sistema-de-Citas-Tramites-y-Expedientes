@extends('layouts.public')

@section('title', 'Pase Digital de Turno #' . $cita->ID_Citas)
@section('meta_description', 'Comprobante y pase oficial con código QR para turno de atención en SETC.')

@section('breadcrumb')
    <a href="{{ route('home') }}" class="breadcrumb-item">SETC</a>
    <span class="breadcrumb-separator material-symbols-outlined">chevron_right</span>
    <a href="{{ route('citas.index') }}" class="breadcrumb-item">Citas</a>
    <span class="breadcrumb-separator material-symbols-outlined">chevron_right</span>
    <span class="breadcrumb-item current">Pase #{{ $cita->ID_Citas }}</span>
@endsection

@section('content')
@if(!empty($otroRevisor))
<div class="max-w-lg mx-auto px-6 py-16 w-full">
    <div class="fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs flex items-center justify-center p-4" role="dialog" aria-modal="true">
        <div class="bg-white dark:bg-[#111f33] rounded-2xl border border-rose-200 dark:border-rose-900 shadow-2xl max-w-md w-full p-6 space-y-5 text-center">
            <div class="w-14 h-14 rounded-2xl bg-rose-100 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 flex items-center justify-center mx-auto">
                <span class="material-symbols-outlined text-3xl">gpp_bad</span>
            </div>
            <div class="space-y-2">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white" style="font-family: var(--font-display);">
                    Cita asignada a otro revisor
                </h2>
                <p class="text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                    Esta cita corresponde a otro revisor técnico ({{ $cita->revisor?->Nombre ?? 'otro especialista' }}). No tienes autorización para consultar este pase ni marcar la asistencia del solicitante.
                </p>
            </div>
            <div class="pt-2">
                <a href="{{ route('portal.citas') }}"
                   class="w-full inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-[#001229] dark:bg-blue-600 hover:bg-[#0f2744] dark:hover:bg-blue-700 text-white text-sm font-semibold transition-colors">
                    <span class="material-symbols-outlined text-base">arrow_back</span>
                    <span>Volver a Mis Citas Asignadas</span>
                </a>
            </div>
        </div>
    </div>
</div>
@else
<div class="max-w-3xl mx-auto px-3 sm:px-6 lg:px-12 py-4 sm:py-10 w-full space-y-4 sm:space-y-8 overflow-x-hidden" x-data="{ confirmAsistencia: false }">
    {{-- Acción móvil exclusiva para el Revisor Técnico asignado --}}
    @if(!empty($esRevisorAsignado))
        <div class="md:hidden p-4 rounded-2xl bg-blue-50 dark:bg-blue-950/50 border-2 border-[#0051d5] dark:border-blue-700 shadow-sm space-y-3">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-[#0051d5] text-white flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-xl">verified_user</span>
                </div>
                <div class="min-w-0 flex-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#0051d5] dark:text-blue-300 block">Validación en Ventanilla</span>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Control de Asistencia de Cita</h2>
                </div>
            </div>

            @if(in_array($cita->Estado_Citas, ['Programada', 'Confirmada'], true))
                <button type="button"
                        @click="confirmAsistencia = true"
                        class="w-full py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold flex items-center justify-center gap-2 shadow-sm transition-colors cursor-pointer">
                    <span class="material-symbols-outlined text-lg">how_to_reg</span>
                    <span>Marcar Asistencia del Solicitante</span>
                </button>
            @elseif($cita->Estado_Citas === 'Atendida')
                <div class="p-3 rounded-xl bg-emerald-100 dark:bg-emerald-950/60 border border-emerald-300 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-xs font-bold flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-base">check_circle</span>
                    <span>La asistencia de esta cita ya fue registrada.</span>
                </div>
            @else
                <div class="p-3 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-semibold text-center">
                    Cita en estado: {{ $cita->Estado_Citas }} (no disponible para marcar asistencia).
                </div>
            @endif
        </div>

        {{-- Ventana de confirmación para marcar asistencia --}}
        <div x-show="confirmAsistencia"
             x-cloak
             class="fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs flex items-center justify-center p-4"
             role="dialog"
             aria-modal="true">
            <div @click.away="confirmAsistencia = false"
                 class="bg-white dark:bg-[#111f33] rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xl max-w-md w-full p-6 space-y-5">
                <div class="flex items-start gap-3">
                    <div class="w-11 h-11 rounded-xl bg-emerald-100 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-2xl">how_to_reg</span>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Confirmar asistencia</h3>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-1 leading-relaxed">
                            ¿Confirmas que <strong>{{ $cita->usuario?->Nombre ?? 'el solicitante' }}</strong> se presentó a la cita <strong>#{{ $cita->ID_Citas }}</strong> ({{ $cita->Fecha ? \Carbon\Carbon::parse($cita->Fecha)->translatedFormat('d/m/Y') : '' }} a las {{ substr((string)$cita->Hora, 0, 5) }} hrs)?
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3 pt-1">
                    <button type="button"
                            @click="confirmAsistencia = false"
                            class="flex-1 py-2.5 px-4 rounded-xl border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors cursor-pointer">
                        Cancelar
                    </button>
                    <form action="{{ route('portal.citas.estado', $cita->ID_Citas) }}" method="POST" class="flex-1">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="estado_citas" value="Atendida">
                        <button type="submit"
                                class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors cursor-pointer">
                            Confirmar Asistencia
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endif

    {{-- Notificación de éxito y acciones de descarga (solo para ciudadano/supervisión, oculta para el revisor en ventanilla) --}}
    @if(empty($esRevisorAsignado))
        <div class="p-3 sm:p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-xs sm:text-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs">
            <div class="flex items-center gap-2.5">
                <span class="material-symbols-outlined text-emerald-600 dark:text-emerald-400 text-xl shrink-0">check_circle</span>
                <span class="font-semibold leading-snug">¡Cita confirmada exitosamente! Tu turno ha sido reservado.</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ route('citas.pase.pdf', $cita->ID_Citas) }}?descargar=1"
                   class="px-3.5 py-1.5 bg-[#0051d5] hover:bg-[#1d4ed8] text-white rounded-lg text-xs font-semibold transition-colors flex items-center gap-1.5 cursor-pointer shadow-xs">
                    <span class="material-symbols-outlined text-sm">download</span>
                    <span>Descargar PDF</span>
                </a>
                <a href="{{ route('citas.pase.pdf', $cita->ID_Citas) }}"
                   target="_blank"
                   class="px-3.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold transition-colors flex items-center gap-1.5 cursor-pointer shadow-xs">
                    <span class="material-symbols-outlined text-sm">print</span>
                    <span>Imprimir Pase</span>
                </a>
            </div>
        </div>
    @endif

    {{-- Ticket / Pase Digital --}}
    <div class="bg-white dark:bg-[#111f33] rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-md overflow-hidden relative" id="pase-imprimible">
        {{-- Cabecera Institucional del Pase --}}
        <div class="bg-[#001229] dark:bg-[#070e17] text-white p-4 sm:p-8 flex flex-wrap items-center justify-between gap-3 sm:gap-4 border-b border-slate-800">
            <div class="flex items-center gap-3 min-w-0">
                <img src="{{ asset('images/logo.png') }}" alt="Logo SETC" class="h-9 sm:h-10 w-auto object-contain bg-white/10 rounded-xl p-1 shrink-0">
                <div class="min-w-0">
                    <h1 class="text-base sm:text-xl font-bold tracking-tight truncate" style="font-family: var(--font-display);">SETC • Pase Digital Oficial</h1>
                    <span class="text-[11px] sm:text-xs text-slate-300 block truncate">Gobierno Digital e Innovación Telemática</span>
                </div>
            </div>
            <div class="text-left sm:text-right shrink-0">
                <span class="block text-[10px] sm:text-[11px] text-[#85f8c4] font-semibold uppercase tracking-wider">Estado</span>
                <span class="inline-flex items-center gap-1 text-xs sm:text-sm font-bold text-white">
                    <span class="w-2 h-2 rounded-full bg-[#10b981]"></span>
                    {{ $cita->Estado_Citas }}
                </span>
            </div>
        </div>

        {{-- Cuerpo del Pase --}}
        <div class="p-4 sm:p-8 space-y-5 sm:space-y-8">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 sm:gap-8 items-center border-b border-slate-100 dark:border-slate-800 pb-5 sm:pb-8">
                {{-- QR --}}
                <div class="flex flex-col items-center justify-center p-4 sm:p-6 bg-[#eff4ff]/60 dark:bg-slate-800/60 border border-[#dce9ff] dark:border-slate-700 rounded-2xl text-center space-y-3">
                    <div class="p-3 sm:p-4 bg-white dark:bg-slate-900 rounded-xl shadow-xs border border-slate-200 dark:border-slate-700 inline-block max-w-full [&_svg]:max-w-full [&_svg]:h-auto">
                        {!! \SimpleSoftwareIO\QrCode\Facades\QrCode::size(150)->generate($qrUrl ?? route('citas.pase', ['idCita' => $cita->ID_Citas])) !!}
                    </div>
                    <div class="space-y-0.5">
                        <span class="text-[11px] text-slate-400 font-mono block">CÓDIGO DE VALIDACIÓN</span>
                        <span class="text-sm sm:text-base font-bold font-mono text-[#001229] dark:text-white">TURNO-{{ str_pad((string)$cita->ID_Citas, 5, '0', STR_PAD_LEFT) }}</span>
                    </div>
                </div>

                {{-- Datos Principales --}}
                <div class="space-y-3 sm:space-y-4 text-xs min-w-0">
                    <div class="min-w-0">
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Ciudadano Solicitante</span>
                        <span class="text-sm font-bold text-[#0b1c30] dark:text-white break-words block">{{ $cita->usuario?->Nombre ?? auth()->user()->Nombre }}</span>
                        <span class="text-slate-500 dark:text-slate-400 block break-all">{{ $cita->usuario?->Email ?? auth()->user()->Email }}</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 pt-1 sm:pt-2">
                        <div>
                            <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Fecha Programada</span>
                            <span class="text-sm font-bold text-[#0051d5] dark:text-blue-400 capitalize break-words">
                                {{ $cita->Fecha ? \Carbon\Carbon::parse($cita->Fecha)->translatedFormat('l, d \d\e F \d\e Y') : '' }}
                            </span>
                        </div>
                        <div>
                            <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Horario de Turno</span>
                            <span class="text-sm font-bold text-[#001229] dark:text-white">{{ substr((string)$cita->Hora, 0, 5) }} hrs</span>
                        </div>
                    </div>

                    @if ($cita->solicitud)
                        <div class="pt-2">
                            <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Expediente Vinculado</span>
                            <span class="text-xs font-mono font-bold text-[#0051d5] dark:text-blue-400">{{ $cita->solicitud->folio?->Codigo_Folio ?? '#' . $cita->solicitud->ID_Solicitud }}</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 block">{{ $cita->solicitud->versionTramite?->tipoTramite?->Nombre }}</span>
                        </div>
                    @endif

                    @if ($cita->revisor)
                        <div class="pt-2">
                            <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Especialista / Revisor Asignado</span>
                            <span class="text-xs font-semibold text-[#0051d5] dark:text-blue-400 flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm">badge</span>
                                <span>{{ $cita->revisor->Nombre }}</span>
                            </span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 block">{{ $cita->revisor->Email }}</span>
                        </div>
                    @endif

                    <div class="pt-2">
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Sede de Atención</span>
                        <span class="text-xs font-semibold text-[#0b1c30] dark:text-white">Sede Central • Mesa de Control y Dictamen</span>
                        <span class="text-[11px] text-slate-500 dark:text-slate-400 block">Ventanilla 08 • Atención Ciudadana</span>
                    </div>
                </div>
            </div>

            {{-- Instrucciones --}}
            <div class="space-y-2 text-xs text-[#44474d] dark:text-slate-300 bg-slate-50 dark:bg-slate-800/60 p-4 rounded-xl border border-slate-200 dark:border-slate-700">
                <span class="font-bold text-[#001229] dark:text-white block flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-base text-[#0051d5] dark:text-blue-400">info</span>
                    Recomendaciones para el día de tu turno
                </span>
                <ul class="list-disc list-inside space-y-1 text-slate-600 dark:text-slate-300 pl-1">
                    <li>Presenta este código QR impreso o en la pantalla de tu dispositivo móvil 10 minutos antes de tu horario.</li>
                    <li>Porta tu identificación oficial vigente con fotografía.</li>
                    <li>Tu expediente ya cuenta con recaudos aprobados previamente por el revisor técnico.</li>
                </ul>
            </div>
        </div>
    </div>

    {{-- Botones de Navegación --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        @if(!empty($esRevisorAsignado))
            <a href="{{ route('portal.citas') }}" class="text-xs text-[#0051d5] dark:text-blue-400 font-semibold hover:underline flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">arrow_back</span>
                <span>Volver a Mis Citas Asignadas</span>
            </a>
        @else
            <a href="{{ route('citas.index') }}" class="text-xs text-[#0051d5] dark:text-blue-400 font-semibold hover:underline flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">arrow_back</span>
                <span>Volver a mis citas</span>
            </a>
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('profile.show') }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#eff4ff] dark:bg-blue-950/60 hover:bg-[#dce9ff] dark:hover:bg-blue-900/60 text-[#0051d5] dark:text-blue-300 text-xs font-semibold transition-colors">
                    <span class="material-symbols-outlined text-sm">person</span>
                    <span>Ver en Mi Perfil</span>
                </a>
                <a href="{{ route('expedientes.index') }}" class="text-xs text-slate-600 dark:text-slate-400 hover:text-[#001229] dark:hover:text-white font-medium">
                    Ir a mis expedientes
                </a>
            </div>
        @endif
    </div>
</div>
@endif

<style>
    @media print {
        header, nav, footer, .breadcrumb-item, .breadcrumb-separator, #asistente-setc, a, button, .shadow-xs, .shadow-md {
            display: none !important;
        }
        body {
            background: #ffffff !important;
            padding: 0 !important;
            margin: 0 !important;
        }
        #pase-imprimible {
            border: none !important;
            box-shadow: none !important;
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
        }
    }
</style>
@endsection
