@extends('layouts.public')

@section('title', 'Registro Ciudadano')
@section('meta_description', 'Crea tu cuenta en la Ventanilla Única Digital del SETC para gestionar tus trámites institucionales.')

@section('breadcrumb')
    <a href="{{ route('home') }}" class="breadcrumb-item">SETC</a>
    <span class="breadcrumb-separator material-symbols-outlined">chevron_right</span>
    <span class="breadcrumb-item current">Registro Ciudadano</span>
@endsection

@section('content')
<div class="min-h-[calc(100vh-14rem)] flex items-center justify-center py-12 px-6 lg:px-12">
    <div class="w-full max-w-lg space-y-8">
        {{-- Card de Registro --}}
        <div class="bg-white dark:bg-[#0e1c2e] rounded-2xl shadow-sm border border-slate-200/80 dark:border-slate-800 p-8 sm:p-10 relative overflow-hidden">
            <div class="absolute top-0 left-0 right-0 h-1.5 bg-gradient-to-r from-[#0051d5] via-[#85f8c4] to-[#001229]"></div>

            {{-- Cabecera --}}
            <div class="space-y-3 text-center mb-8">
                <div class="flex justify-center mb-3">
                    <img src="{{ asset('images/logo.png') }}" alt="Logo SETC" class="h-20 sm:h-24 w-auto object-contain drop-shadow-sm transition-transform duration-200 hover:scale-105">
                </div>
                <h1 class="text-2xl font-bold tracking-tight text-[#001229] dark:text-white" style="font-family: var(--font-display);">
                    Crear Cuenta Ciudadana
                </h1>
                <p class="text-sm text-[#44474d] dark:text-slate-400">
                    Únete a la plataforma telemática para iniciar solicitudes, adjuntar recaudos y agendar citas en línea.
                </p>
            </div>

            @if ($errors->any())
                <div class="mb-6 p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-sm flex items-start gap-3">
                    <span class="material-symbols-outlined text-rose-600 dark:text-rose-400 text-lg shrink-0 mt-0.5">error</span>
                    <div>
                        <span class="font-semibold block">Por favor corrige los siguientes datos:</span>
                        <ul class="list-disc list-inside text-xs mt-1 space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            {{-- Formulario --}}
            <form action="{{ route('register') }}" method="POST" class="space-y-5">
                @csrf

                {{-- Nombre(s) y Apellidos --}}
                <div class="space-y-4">
                    <div class="space-y-1.5">
                        <label for="nombres" class="block text-sm font-semibold text-[#0b1c30] dark:text-slate-200">
                            Nombre(s)
                        </label>
                        <div class="relative">
                            <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 text-lg pointer-events-none">badge</span>
                            <input type="text"
                                   id="nombres"
                                   name="nombres"
                                   value="{{ old('nombres') }}"
                                   required
                                   maxlength="60"
                                   pattern="[A-Za-zÁÉÍÓÚáéíóúÑñÜü\s]+"
                                   title="Solo se permiten letras y espacios, sin números ni símbolos"
                                   oninput="this.value = this.value.replace(/[^\p{L}\s]/gu, '')"
                                   placeholder="Ej. María Elena"
                                   class="w-full pl-10 pr-4 py-2.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0b1624] text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500 text-sm focus:outline-none focus:ring-2 focus:ring-[#0051d5] focus:border-transparent transition-all @error('nombres') border-rose-400 ring-1 ring-rose-400 @enderror">
                        </div>
                        @error('nombres')
                            <p class="text-xs text-rose-600 dark:text-rose-400 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label for="apellido_paterno" class="block text-sm font-semibold text-[#0b1c30] dark:text-slate-200">
                                Apellido Paterno
                            </label>
                            <div class="relative">
                                <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 text-lg pointer-events-none">person</span>
                                <input type="text"
                                       id="apellido_paterno"
                                       name="apellido_paterno"
                                       value="{{ old('apellido_paterno') }}"
                                       required
                                       maxlength="45"
                                       pattern="[A-Za-zÁÉÍÓÚáéíóúÑñÜü\s]+"
                                       title="Solo se permiten letras y espacios, sin números ni símbolos"
                                       oninput="this.value = this.value.replace(/[^\p{L}\s]/gu, '')"
                                       placeholder="Ej. Morales"
                                       class="w-full pl-10 pr-4 py-2.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0b1624] text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500 text-sm focus:outline-none focus:ring-2 focus:ring-[#0051d5] focus:border-transparent transition-all @error('apellido_paterno') border-rose-400 ring-1 ring-rose-400 @enderror">
                            </div>
                            @error('apellido_paterno')
                                <p class="text-xs text-rose-600 dark:text-rose-400 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-1.5">
                            <label for="apellido_materno" class="block text-sm font-semibold text-[#0b1c30] dark:text-slate-200">
                                Apellido Materno
                            </label>
                            <div class="relative">
                                <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 text-lg pointer-events-none">person</span>
                                <input type="text"
                                       id="apellido_materno"
                                       name="apellido_materno"
                                       value="{{ old('apellido_materno') }}"
                                       required
                                       maxlength="45"
                                       pattern="[A-Za-zÁÉÍÓÚáéíóúÑñÜü\s]+"
                                       title="Solo se permiten letras y espacios, sin números ni símbolos"
                                       oninput="this.value = this.value.replace(/[^\p{L}\s]/gu, '')"
                                       placeholder="Ej. Castro"
                                       class="w-full pl-10 pr-4 py-2.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0b1624] text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500 text-sm focus:outline-none focus:ring-2 focus:ring-[#0051d5] focus:border-transparent transition-all @error('apellido_materno') border-rose-400 ring-1 ring-rose-400 @enderror">
                            </div>
                            @error('apellido_materno')
                                <p class="text-xs text-rose-600 dark:text-rose-400 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                {{-- Correo Electrónico --}}
                <div class="space-y-1.5">
                    <label for="email" class="block text-sm font-semibold text-[#0b1c30] dark:text-slate-200">
                        Correo Electrónico
                    </label>
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 text-lg pointer-events-none">mail</span>
                        <input type="email"
                               id="email"
                               name="email"
                               value="{{ old('email') }}"
                               required
                               placeholder="tu.correo@dominio.com"
                               class="w-full pl-10 pr-4 py-2.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0b1624] text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500 text-sm focus:outline-none focus:ring-2 focus:ring-[#0051d5] focus:border-transparent transition-all @error('email') border-rose-400 ring-1 ring-rose-400 @enderror">
                    </div>
                    @error('email')
                        <p class="text-xs text-rose-600 dark:text-rose-400 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Contraseña --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <label for="password" class="block text-sm font-semibold text-[#0b1c30] dark:text-slate-200">
                            Contraseña
                        </label>
                        <div class="relative">
                            <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 text-lg pointer-events-none">lock</span>
                            <input type="password"
                                   id="password"
                                   name="password"
                                   required
                                   placeholder="Mín. 8 caracteres"
                                   class="w-full pl-10 pr-4 py-2.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0b1624] text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500 text-sm focus:outline-none focus:ring-2 focus:ring-[#0051d5] focus:border-transparent transition-all @error('password') border-rose-400 ring-1 ring-rose-400 @enderror">
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label for="password_confirmation" class="block text-sm font-semibold text-[#0b1c30] dark:text-slate-200">
                            Confirmar Contraseña
                        </label>
                        <div class="relative">
                            <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500 text-lg pointer-events-none">lock_reset</span>
                            <input type="password"
                                   id="password_confirmation"
                                   name="password_confirmation"
                                   required
                                   placeholder="Repite la contraseña"
                                   class="w-full pl-10 pr-4 py-2.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0b1624] text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500 text-sm focus:outline-none focus:ring-2 focus:ring-[#0051d5] focus:border-transparent transition-all">
                        </div>
                    </div>
                </div>

                {{-- Términos --}}
                <div class="p-3.5 rounded-xl bg-[#eff4ff] dark:bg-blue-950/60 border border-blue-100 dark:border-blue-900/60 text-xs text-[#44474d] dark:text-slate-300 flex items-start gap-2.5">
                    <span class="material-symbols-outlined text-[#0051d5] dark:text-blue-400 text-base shrink-0 mt-0.5">policy</span>
                    <span>
                        Al registrarte aceptas las condiciones de uso telemático del Sistema de Expedientes de Trámites y Citas (SETC) y el tratamiento protegido de tus datos conforme a la legislación de transparencia y privacidad.
                    </span>
                </div>

                {{-- Botón Submit --}}
                <button type="submit"
                        class="w-full h-11 bg-[#0051d5] hover:bg-[#003ea8] text-white rounded-lg font-semibold text-sm transition-all duration-200 flex items-center justify-center gap-2 shadow-sm hover:shadow active:scale-[0.99] focus:outline-none focus:ring-2 focus:ring-[#0051d5] focus:ring-offset-2 cursor-pointer">
                    <span class="material-symbols-outlined text-lg">check_circle</span>
                    <span>Completar Registro</span>
                </button>
            </form>

            {{-- Pie --}}
            <div class="mt-8 pt-6 border-t border-slate-100 dark:border-slate-800 text-center">
                <p class="text-sm text-[#44474d] dark:text-slate-400">
                    ¿Ya cuentas con usuario en la plataforma?
                    <a href="{{ route('login') }}" class="text-[#0051d5] dark:text-blue-400 font-semibold hover:underline ml-1">
                        Inicia sesión aquí
                    </a>
                </p>
            </div>
        </div>
    </div>
</div>
@endsection
