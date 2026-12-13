@extends('layouts.app')

@section('title', __('messages.home_title'))
@section('description', __('messages.home_meta_description'))

@section('content')
<div class="flex-1 flex items-center justify-center p-4 transition-colors">
    <div class="w-full max-w-5xl">
        <div
            x-data="secretForm"
            @paste.window="handlePaste($event)"
            x-cloak
            class="card-accent relative z-20 md:bg-white/80 md:dark:bg-slate-800/50 md:backdrop-blur-xl md:border md:border-gray-200 md:dark:border-slate-700/50 md:rounded-2xl md:shadow-2xl transition-colors"
        >
            <div class="grid lg:grid-cols-2">
                {{-- Left: Branding & Value Proposition --}}
                {{-- On phones the details move below the form, so the tool fits in the first screen --}}
                <div class="max-md:contents p-6 md:p-8 lg:p-12 flex flex-col justify-center md:bg-linear-to-br md:from-violet-600/5 md:to-indigo-600/5 md:dark:from-violet-600/10 md:dark:to-indigo-600/10 md:border-b lg:border-b-0 lg:border-r md:border-gray-200 md:dark:border-slate-700/50 transition-colors">
                    <div class="max-md:order-1 max-md:px-6 max-md:pt-6">
                    <div class="flex items-center gap-4 mb-4">
                        <div class="logo-icon flex items-center justify-center w-14 h-14 rounded-2xl bg-linear-to-br from-violet-500/0 to-indigo-600 shrink-0" aria-hidden="true">
                            <x-icon.lock class="w-7 h-7 text-white" />
                        </div>
                        <h1 class="text-3xl font-bold text-gray-900 dark:text-white tracking-tight transition-colors">
                            Secret Drop
                        </h1>
                    </div>

                    <p class="text-lg font-medium text-gray-900 dark:text-white mb-2 transition-colors">
                        {{ __('messages.home_hook') }}
                    </p>
                    </div>

                    <div class="max-md:order-3 max-md:mx-6 max-md:py-6 max-md:border-t border-gray-200 dark:border-slate-700/50">
                    <p class="text-gray-600 dark:text-slate-400 mb-8 transition-colors">
                        {{ __('messages.home_answer_target') }}
                    </p>

                    <ul class="space-y-3 text-sm">
                        <li class="flex items-center gap-3 text-gray-700 dark:text-slate-300 transition-colors">
                            <x-icon.check class="w-5 h-5 text-emerald-700 dark:text-emerald-300 shrink-0" />
                            {{ __('messages.feature_secure_by_design') }}
                        </li>
                        <li class="flex items-center gap-3 text-gray-700 dark:text-slate-300 transition-colors">
                            <x-icon.check class="w-5 h-5 text-emerald-700 dark:text-emerald-300 shrink-0" />
                            {{ __('messages.feature_no_account') }}
                        </li>
                        <li class="flex items-center gap-3 text-gray-700 dark:text-slate-300 transition-colors">
                            <x-icon.check class="w-5 h-5 text-emerald-700 dark:text-emerald-300 shrink-0" />
                            {{ __('messages.feature_hosted_france') }}
                        </li>
                        <li class="flex items-center gap-3 text-gray-700 dark:text-slate-300 transition-colors">
                            <x-icon.check class="w-5 h-5 text-emerald-700 dark:text-emerald-300 shrink-0" />
                            {{ __('messages.feature_open_source') }}
                        </li>
                    </ul>

                    <div class="mt-8 pt-6 border-t border-gray-200 dark:border-slate-700/50">
                        <a href="{{ localized_route('how-it-works') }}" class="text-sm text-violet-600 dark:text-violet-400 hover:text-violet-700 dark:hover:text-violet-300 transition-colors">
                            {{ __('messages.faq_see_how') }} <span aria-hidden="true" class="inline-block rtl:-scale-x-100">&rarr;</span>
                        </a>
                    </div>
                    </div>
                </div>

                {{-- Right: Form --}}
                <div class="max-md:order-2 p-6 md:p-8 lg:p-12 flex flex-col justify-center">
                    {{-- Form --}}
                    <form x-show="!shareUrl" @submit.prevent="handleSubmit" @keydown.ctrl.enter.prevent="handleSubmit()" @keydown.meta.enter.prevent="handleSubmit()" class="space-y-5" autocomplete="off">
                        {{-- Honeypot: invisible to users, bots fill it --}}
                        <div class="absolute -left-[9999px]" aria-hidden="true">
                            <label for="website">Website</label>
                            <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
                        </div>

                        {{-- Mode tabs --}}
                        <div class="flex rounded-xl bg-gray-100 dark:bg-slate-900/50 p-1" role="tablist" aria-label="{{ __('messages.tab_text') }} / {{ __('messages.tab_file') }}" @keydown="handleTabKeydown($event)">
                            <button
                                type="button"
                                id="tab-text"
                                role="tab"
                                :aria-selected="mode === 'text'"
                                :tabindex="mode === 'text' ? 0 : -1"
                                aria-controls="tabpanel-text"
                                @click="setModeText()"
                                :class="mode === 'text' ? 'bg-white dark:bg-slate-700 text-gray-900 dark:text-white shadow' : 'text-gray-600 dark:text-slate-400 hover:text-gray-900 dark:hover:text-slate-200'"
                                class="flex-1 flex items-center justify-center gap-2 py-2 px-4 rounded-xl text-sm font-medium transition cursor-pointer"
                            >
                                <x-icon.document class="w-4 h-4" />
                                {{ __('messages.tab_text') }}
                            </button>
                            <button
                                type="button"
                                id="tab-file"
                                role="tab"
                                :aria-selected="mode === 'file'"
                                :tabindex="mode === 'file' ? 0 : -1"
                                aria-controls="tabpanel-file"
                                @click="setModeFile()"
                                :class="mode === 'file' ? 'bg-white dark:bg-slate-700 text-gray-900 dark:text-white shadow' : 'text-gray-600 dark:text-slate-400 hover:text-gray-900 dark:hover:text-slate-200'"
                                class="flex-1 flex items-center justify-center gap-2 py-2 px-4 rounded-xl text-sm font-medium transition cursor-pointer"
                            >
                                <x-icon.file class="w-4 h-4" />
                                {{ __('messages.tab_file') }}
                            </button>
                        </div>

                        {{-- Text mode: Secret textarea --}}
                        <div x-show="mode === 'text'" id="tabpanel-text" role="tabpanel" aria-labelledby="tab-text">
                            <label for="secret" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2 transition-colors">
                                {{ __('messages.your_secret') }}
                            </label>
                            <div class="relative">
                                <textarea
                                    id="secret"
                                    x-ref="secretInput"
                                    dir="auto"
                                    spellcheck="false"
                                    autocorrect="off"
                                    autocapitalize="off"
                                    x-model="secret"
                                    placeholder="{{ __('messages.secret_placeholder') }}"
                                    class="block w-full h-28 min-h-28 max-h-[60vh] px-4 py-3 pb-6 font-mono text-sm placeholder:font-sans placeholder:text-base bg-gray-50 dark:bg-slate-900/50 border border-gray-500/80 dark:border-slate-500 rounded-xl text-gray-900 dark:text-white placeholder-gray-500 dark:placeholder-slate-400 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:border-violet-500/50 transition-colors resize-y"
                                ></textarea>
                                <div class="absolute bottom-1.5 end-7 text-xs tabular-nums pointer-events-none" aria-hidden="true" :class="isSecretTooLong() ? 'text-red-500 dark:text-red-400' : 'text-gray-500 dark:text-slate-400'" x-text="secretCounterLabel()"></div>
                            </div>
                        </div>

                        {{-- File mode: Drag & drop zone --}}
                        {{-- Note: both tabpanels share this container; file panel starts here --}}
                        <div x-show="mode === 'file'" x-cloak id="tabpanel-file" role="tabpanel" aria-labelledby="tab-file">
                            <label for="fileInput" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2 transition-colors">
                                {{ __('messages.your_file') }}
                            </label>

                            {{-- Drop zone (when no file selected) --}}
                            <div
                                x-show="!file"
                                @dragover.prevent="isDragging = true"
                                @dragleave.prevent="isDragging = false"
                                @drop.prevent="handleFileDrop($event)"
                                :class="isDragging ? 'border-violet-500 bg-violet-50 dark:bg-violet-500/10' : 'border-gray-500/80 dark:border-slate-500 hover:border-gray-400 dark:hover:border-slate-500'"
                                class="relative flex flex-col items-center justify-center h-28 border border-dashed rounded-xl cursor-pointer transition"
                            >
                                <input
                                    id="fileInput"
                                    type="file"
                                    @change="handleFileSelect($event)"
                                    class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                                >
                                <x-icon.upload class="w-8 h-8 mb-2 text-gray-500 dark:text-slate-400" />
                                <p class="text-sm text-gray-600 dark:text-slate-400">
                                    <span class="font-medium text-violet-600 dark:text-violet-400">{{ __('messages.file_drop_click') }}</span> {{ __('messages.file_drop_or_drag') }}
                                </p>
                                <p class="mt-1 text-xs text-gray-600 dark:text-slate-400">
                                    {{ __('messages.file_max_size') }}
                                </p>
                            </div>

                            {{-- File preview (when file selected) --}}
                            <div
                                x-show="file"
                                class="flex items-center gap-4 p-4 h-28 bg-gray-50 dark:bg-slate-900/50 border border-gray-500/80 dark:border-slate-500 rounded-xl"
                            >
                                <div class="flex items-center justify-center w-12 h-12 rounded-xl bg-violet-100 dark:bg-violet-500/10 shrink-0">
                                    <x-icon.file class="w-6 h-6 text-violet-600 dark:text-violet-400" />
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-gray-900 dark:text-white truncate" x-text="fileName()"></p>
                                    <p class="text-xs text-gray-500 dark:text-slate-400" x-text="fileSizeFormatted()"></p>
                                </div>
                                <button
                                    type="button"
                                    @click="removeFile()"
                                    aria-label="{{ __('messages.a11y_remove_file') }}"
                                    class="p-2 text-gray-400 hover:text-red-500 dark:text-slate-400 dark:hover:text-red-400 transition cursor-pointer"
                                >
                                    <x-icon.x-mark class="w-5 h-5" />
                                </button>
                            </div>
                        </div>

                        {{-- Options grid --}}
                        <div class="grid grid-cols-2 gap-4">
                            {{-- Expiration --}}
                            <div>
                                <div class="flex items-center gap-1.5 mb-2">
                                    <label for="expiration" class="block text-sm font-medium text-gray-700 dark:text-slate-300 transition-colors">
                                        {{ __('messages.expires_in') }}
                                    </label>
                                    <x-hint-tooltip id="expirationHint" :text="__('messages.expires_in_hint')" />
                                </div>
                                <select
                                    id="expiration"
                                    x-model="expiration"
                                    class="w-full h-11 px-4 bg-gray-50 dark:bg-slate-900/50 border border-gray-500/80 dark:border-slate-500 rounded-xl text-gray-900 dark:text-white focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:border-violet-500/50 transition"
                                >
                                    @foreach(array_keys(config('secrets.expirations')) as $key)
                                        <option value="{{ $key }}">{{ __("messages.expiration_{$key}") }}</option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- Max views --}}
                            <div>
                                <div class="flex items-center gap-1.5 mb-2">
                                    <label for="maxViews" class="block text-sm font-medium text-gray-700 dark:text-slate-300 transition-colors">
                                        {{ __('messages.max_reads') }}
                                    </label>
                                    <x-hint-tooltip id="maxViewsHint" :text="__('messages.max_reads_hint')" position="end" />
                                </div>
                                <input
                                    id="maxViews"
                                    type="number"
                                    inputmode="numeric"
                                    x-model="maxViews"
                                    min="1"
                                    max="{{ config('secrets.max_views_ceiling') }}"
                                    autocomplete="off"
                                    placeholder="{{ __('messages.max_reads_placeholder') }}"
                                    class="w-full h-11 px-4 bg-gray-50 dark:bg-slate-900/50 border border-gray-500/80 dark:border-slate-500 rounded-xl text-gray-900 dark:text-white placeholder-gray-500 dark:placeholder-slate-400 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:border-violet-500/50 transition"
                                >
                            </div>
                        </div>

                        {{-- Collapsible options --}}
                        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                            <button
                                type="button"
                                @click="showAdvanced = !showAdvanced"
                                :aria-expanded="showAdvanced"
                                aria-controls="advancedOptions"
                                class="flex items-center gap-2 whitespace-nowrap text-sm text-gray-500 dark:text-slate-400 hover:text-gray-900 dark:hover:text-white transition cursor-pointer"
                            >
                                <x-icon.chevron-right class="w-4 h-4 transition-transform rtl:-scale-x-100" x-bind:class="{ 'rotate-90 rtl:-rotate-90': showAdvanced }" />
                                {{ __('messages.advanced_options') }}
                            </button>

                            {{-- Max security CTA: loud on purpose, it invites visitors to watch the strict settings apply --}}
                            <button
                                type="button"
                                @click="toggleMaxSecurity()"
                                :aria-pressed="isMaxSecurity() ? 'true' : 'false'"
                                class="ms-auto flex items-center justify-center gap-1.5 whitespace-nowrap text-xs font-medium px-3 py-1.5 rounded-xl transition cursor-pointer"
                                :class="isMaxSecurity() ? 'bg-amber-500/15 text-amber-800 dark:text-amber-200 ring-1 ring-inset ring-amber-500/50 hover:bg-amber-500/25' : 'bg-amber-500 text-amber-950 hover:bg-amber-400 shadow-sm hover:shadow'"
                            >
                                <x-icon.shield-check />
                                <span x-text="isMaxSecurity() ? '{{ __('messages.max_security_on') }}' : '{{ __('messages.max_security') }}'">{{ __('messages.max_security') }}</span>
                            </button>
                        </div>

                        {{-- What max security changed, and how to go back --}}
                        <div x-show="isMaxSecurity()" x-cloak class="-mt-1 flex items-start justify-between gap-3 p-3 bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 rounded-xl text-xs">
                            <p role="status" class="text-amber-800 dark:text-amber-200">
                                <span class="font-medium">{{ __('messages.max_security_summary', ['expiration' => __('messages.expiration_'.array_key_first(config('secrets.expirations')))]) }}</span>
                                <span class="block mt-0.5 text-amber-700 dark:text-amber-300">{{ __('messages.max_security_tip') }}</span>
                            </p>
                            <button
                                type="button"
                                @click="undoMaxSecurity()"
                                class="shrink-0 font-medium text-amber-800 dark:text-amber-200 underline underline-offset-2 hover:no-underline cursor-pointer"
                            >
                                {{ __('messages.max_security_undo') }}
                            </button>
                        </div>

                            <div id="advancedOptions" x-show="showAdvanced" x-collapse class="mt-4 space-y-4">
                                {{-- Passphrase --}}
                                <div>
                                    <div class="flex items-center gap-1.5 mb-2">
                                        <label for="passphrase" class="block text-sm font-medium text-gray-700 dark:text-slate-300 transition-colors">
                                            {{ __('messages.passphrase') }}
                                        </label>
                                        <x-hint-tooltip id="passphraseHint" :text="__('messages.passphrase_hint')" />
                                    </div>
                                    <div class="relative">
                                        <input
                                            id="passphrase"
                                            x-ref="passphraseInput"
                                            :aria-invalid="isPassphraseError() ? 'true' : null"
                                            :aria-describedby="isPassphraseError() ? 'passphrase-error' : null"
                                            spellcheck="false"
                                            autocorrect="off"
                                            autocapitalize="off"
                                            :type="showPassphrase ? 'text' : 'password'"
                                            x-model="passphrase"
                                            autocomplete="one-time-code"
                                            data-1p-ignore
                                            data-lpignore="true"
                                            data-bwignore
                                            data-form-type="other"
                                            placeholder="{{ __('messages.passphrase_placeholder') }}"
                                            class="w-full px-4 py-2.5 pe-12 bg-gray-50 dark:bg-slate-900/50 border border-gray-500/80 dark:border-slate-500 rounded-xl text-gray-900 dark:text-white placeholder-gray-500 dark:placeholder-slate-400 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:border-violet-500/50 transition"
                                        >
                                        <button
                                            type="button"
                                            @click="showPassphrase = !showPassphrase"
                                            aria-label="{{ __('messages.a11y_show_passphrase') }}"
                                            :aria-label="passphraseAriaLabel()"
                                            class="absolute end-3 top-1/2 -translate-y-1/2 text-gray-500 dark:text-slate-300 hover:text-gray-700 dark:hover:text-white transition cursor-pointer"
                                        >
                                            <x-icon.eye x-show="!showPassphrase" class="w-5 h-5" />
                                            <x-icon.eye-off x-show="showPassphrase" class="w-5 h-5" />
                                        </button>
                                    </div>
                                    <p id="passphrase-error" x-show="isPassphraseError()" x-cloak role="alert" class="mt-1.5 text-xs text-red-600 dark:text-red-300" x-text="error"></p>
                                    {{-- Passphrase strength indicator --}}
                                    <div
                                        x-show="trimmedPassphrase().length > 0"
                                        x-transition:enter="transition-opacity duration-200"
                                        x-transition:enter-start="opacity-0"
                                        x-transition:enter-end="opacity-100"
                                        class="mt-1.5"
                                    >
                                        <div class="h-1 w-full bg-gray-200 dark:bg-slate-700 rounded-full overflow-hidden" role="progressbar" :aria-valuenow="getPassphraseStrength()" aria-valuemin="0" aria-valuemax="100" :aria-label="'{{ __('messages.passphrase') }}' + ' ' + getPassphraseStrength() + '%'">
                                            <div
                                                class="h-full rounded-full transition-all duration-300"
                                                :class="getPassphraseStrengthClass()"
                                            ></div>
                                        </div>
                                        {{-- Criteria list --}}
                                        <ul class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-xs" aria-label="{{ __('messages.a11y_passphrase_criteria') }}">
                                            <li class="flex items-center gap-1.5 transition-colors" :class="hasMinLength() ? 'text-green-700 dark:text-green-300' : 'text-gray-500 dark:text-slate-400'">
                                                <x-icon.check-circle x-show="hasMinLength()" class="shrink-0" />
                                                <x-icon.x-circle x-show="!hasMinLength()" class="shrink-0" />
                                                <span>{{ __('messages.passphrase_min_length') }}</span>
                                                <span class="sr-only" x-text="hasMinLength() ? '✓' : '✗'"></span>
                                            </li>
                                            <li class="flex items-center gap-1.5 transition-colors" :class="hasLowercase() ? 'text-green-700 dark:text-green-300' : 'text-gray-500 dark:text-slate-400'">
                                                <x-icon.check-circle x-show="hasLowercase()" class="shrink-0" />
                                                <x-icon.x-circle x-show="!hasLowercase()" class="shrink-0" />
                                                <span>{{ __('messages.passphrase_lowercase') }}</span>
                                                <span class="sr-only" x-text="hasLowercase() ? '✓' : '✗'"></span>
                                            </li>
                                            <li class="flex items-center gap-1.5 transition-colors" :class="hasUppercase() ? 'text-green-700 dark:text-green-300' : 'text-gray-500 dark:text-slate-400'">
                                                <x-icon.check-circle x-show="hasUppercase()" class="shrink-0" />
                                                <x-icon.x-circle x-show="!hasUppercase()" class="shrink-0" />
                                                <span>{{ __('messages.passphrase_uppercase') }}</span>
                                                <span class="sr-only" x-text="hasUppercase() ? '✓' : '✗'"></span>
                                            </li>
                                            <li class="flex items-center gap-1.5 transition-colors" :class="hasDigit() ? 'text-green-700 dark:text-green-300' : 'text-gray-500 dark:text-slate-400'">
                                                <x-icon.check-circle x-show="hasDigit()" class="shrink-0" />
                                                <x-icon.x-circle x-show="!hasDigit()" class="shrink-0" />
                                                <span>{{ __('messages.passphrase_digit') }}</span>
                                                <span class="sr-only" x-text="hasDigit() ? '✓' : '✗'"></span>
                                            </li>
                                            <li class="flex items-center gap-1.5 transition-colors" :class="hasSpecial() ? 'text-green-700 dark:text-green-300' : 'text-gray-500 dark:text-slate-400'">
                                                <x-icon.check-circle x-show="hasSpecial()" class="shrink-0" />
                                                <x-icon.x-circle x-show="!hasSpecial()" class="shrink-0" />
                                                <span>{{ __('messages.passphrase_special') }}</span>
                                                <span class="sr-only" x-text="hasSpecial() ? '✓' : '✗'"></span>
                                            </li>
                                        </ul>
                                    </div>
                                </div>

                                <p class="sr-only" aria-live="polite" x-text="passphraseAnnouncement"></p>

                                {{-- Creator email --}}
                                <div>
                                    <label for="creatorEmail" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2 transition-colors">
                                        {{ __('messages.your_email') }}
                                    </label>
                                    <input
                                        id="creatorEmail"
                                        type="email"
                                        x-model="creatorEmail"
                                        autocomplete="off"
                                        placeholder="{{ __('messages.email_placeholder') }}"
                                        class="w-full px-4 py-2.5 bg-gray-50 dark:bg-slate-900/50 border border-gray-500/80 dark:border-slate-500 rounded-xl text-gray-900 dark:text-white placeholder-gray-500 dark:placeholder-slate-400 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:border-violet-500/50 transition"
                                    >
                                    <p class="mt-1.5 text-xs text-gray-600 dark:text-slate-400">
                                        {{ __('messages.email_hint') }}
                                    </p>
                                </div>

                                {{-- Split mode --}}
                                <div class="flex items-start gap-3" x-data="{ showHint: false }">
                                    <label for="splitMode" class="flex items-start gap-3 cursor-pointer group flex-1">
                                        <div class="relative mt-0.5">
                                            <input type="checkbox" id="splitMode" x-model="splitMode" class="sr-only peer">
                                            <div class="w-11 h-6 bg-gray-500/80 dark:bg-slate-500 rounded-full peer-checked:bg-violet-600 peer-focus-visible:ring-2 peer-focus-visible:ring-violet-500 peer-focus-visible:ring-offset-2 transition"></div>
                                            <div class="absolute start-0.5 top-0.5 w-5 h-5 bg-white rounded-full shadow transition peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
                                        </div>
                                        <div>
                                            <span class="text-sm text-gray-600 dark:text-slate-300 group-hover:text-gray-900 dark:group-hover:text-white transition">
                                                {{ __('messages.split_mode') }}
                                            </span>
                                            <p class="mt-0.5 text-xs text-gray-600 dark:text-slate-400">
                                                {{ __('messages.split_mode_hint') }}
                                            </p>
                                        </div>
                                    </label>
                                    <div class="mt-0.5">
                                        <x-hint-tooltip id="splitModeHint" :text="__('messages.split_mode_tooltip')" position="end" />
                                    </div>
                                </div>
                            </div>

                        {{-- Error message --}}
                        <div x-show="error && !powRequired && !isPassphraseError()" x-cloak role="alert" class="p-4 bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 rounded-xl transition-colors">
                            <p class="text-sm text-red-600 dark:text-red-300" x-text="error"></p>
                        </div>

                        {{-- PoW error (shown after solving failure) --}}
                        <div x-show="powRequired && error && !powSolving" x-cloak role="alert" class="p-4 bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 rounded-xl transition-colors">
                            <p class="text-sm text-red-600 dark:text-red-300" x-text="error"></p>
                        </div>

                        {{-- Submit button (always visible, changes state for PoW) --}}
                        <x-btn-primary
                            type="submit"
                            x-bind:disabled="isSubmitting || powSolving"
                            class="w-full"
                        >
                            <span x-show="!isSubmitting && !powSolving">{{ __('messages.btn_encrypt') }}</span>
                            <span x-show="isSubmitting && !powSolving" role="status" class="inline-flex items-center justify-center gap-2">
                                <x-spinner />
                                <span x-text="encryptingButtonText()"></span>
                            </span>
                            <span x-show="powSolving" role="status" class="inline-flex items-center justify-center gap-2">
                                <x-spinner />
                                {{ __('messages.pow_computing') }}
                            </span>
                        </x-btn-primary>
                    </form>

                    {{-- Success state --}}
                    <div x-show="shareUrl" x-cloak class="space-y-6">
                        <div class="text-center">
                            <div class="logo-icon inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-linear-to-br from-emerald-500/0 to-emerald-600 mb-4 transition-colors" style="--accent-rgb: 16, 185, 129" aria-hidden="true">
                                <x-icon.check class="w-7 h-7 text-white" />
                            </div>
                            <h2 x-ref="successHeading" tabindex="-1" class="text-xl font-semibold text-gray-900 dark:text-white transition-colors focus:outline-hidden">{{ __('messages.secret_created') }}</h2>
                            <p x-show="!shareKey" class="mt-1 text-sm text-gray-500 dark:text-slate-400 transition-colors">{{ __('messages.share_link_instruction') }}</p>
                            <p x-show="shareKey" class="mt-1 text-sm text-gray-500 dark:text-slate-400 transition-colors">{{ __('messages.share_split_instruction') }}</p>
                            <p class="mt-3 flex flex-wrap justify-center gap-x-2 gap-y-1 text-xs text-gray-600 dark:text-slate-400 [&>*:not(:first-child)]:before:content-['·'] [&>*:not(:first-child)]:before:me-2 [&>*:not(:first-child)]:before:text-gray-400 dark:[&>*:not(:first-child)]:before:text-slate-500 transition-colors">
                                <span x-show="expireAtLabel()">{{ __('messages.recap_expires') }} <time class="font-medium text-gray-900 dark:text-slate-200 tabular-nums" :datetime="expireAt" x-text="expireAtLabel()"></time></span>
                                <span>{{ __('messages.max_reads') }}{{ app()->getLocale() === 'fr' ? "\u{00A0}:" : ':' }} <span class="font-medium text-gray-900 dark:text-slate-200 tabular-nums" x-text="maxViews || '{{ __('messages.max_reads_placeholder') }}'"></span></span>
                                <span x-show="passphraseUsed">{{ __('messages.passphrase') }}</span>
                                <span x-show="shareKey">{{ __('messages.recap_split') }}</span>
                            </p>
                        </div>

                        {{-- Standard mode: single URL with key in fragment --}}
                        <div x-show="!shareKey" class="space-y-4">
                            <div class="relative">
                                <label for="shareUrl" class="sr-only">{{ __('messages.share_link_instruction') }}</label>
                                <input
                                    id="shareUrl"
                                    type="text"
                                    readonly
                                    :value="shareUrl"
                                    class="w-full px-4 py-3 pe-24 bg-gray-50 dark:bg-slate-900/50 border border-gray-500/80 dark:border-slate-500 rounded-xl text-gray-900 dark:text-white text-sm font-mono transition-colors"
                                >
                                <button
                                    type="button"
                                    @click="copyToClipboard()"
                                    :aria-label="copied ? '{{ __('messages.btn_copied') }}' : '{{ __('messages.btn_copy') }}'"
                                    class="absolute end-2 top-1/2 -translate-y-1/2 px-3 py-1.5 bg-violet-600 hover:bg-violet-500 text-white text-sm font-medium rounded-xl transition cursor-pointer"
                                >
                                    <span x-show="!copied">{{ __('messages.btn_copy') }}</span>
                                    <span x-show="copied">{{ __('messages.btn_copied') }}</span>
                                </button>
                            </div>

                            <div class="p-3 bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 rounded-xl transition-colors">
                                <p class="text-xs text-amber-700 dark:text-amber-300" x-show="!passphraseUsed">
                                    <strong>{{ __('messages.label_important') }}</strong> {{ __('messages.warning_link_contains_key') }}
                                </p>
                                <p class="text-xs text-amber-700 dark:text-amber-300" x-show="passphraseUsed">
                                    <strong>{{ __('messages.label_important') }}</strong> {{ __('messages.warning_passphrase_required') }}
                                </p>
                                <p class="text-xs text-amber-700 dark:text-amber-300 mt-1">
                                    <strong>{{ __('messages.label_good_to_know') }}</strong>
                                    <span x-show="!maxViews">{{ __('messages.warning_own_link_counts') }}</span>
                                    <span x-show="maxViews">{{ __('messages.warning_own_link_counts_limited') }}</span>
                                </p>
                            </div>
                        </div>

                        {{-- Split mode: separate URL and key --}}
                        <div x-show="shareKey" class="space-y-4">
                            {{-- Share link --}}
                            <div>
                                <label for="shareUrlSplit" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2 transition-colors">
                                    {{ __('messages.share_link_label') }}
                                </label>
                                <div class="relative">
                                    <input
                                        id="shareUrlSplit"
                                        type="text"
                                        readonly
                                        :value="shareUrl"
                                        class="w-full px-4 py-3 pe-24 bg-gray-50 dark:bg-slate-900/50 border border-gray-500/80 dark:border-slate-500 rounded-xl text-gray-900 dark:text-white text-sm font-mono transition-colors"
                                    >
                                    <button
                                        type="button"
                                        @click="copyToClipboard()"
                                        :aria-label="copied ? '{{ __('messages.btn_copied') }}' : '{{ __('messages.btn_copy') }}'"
                                        class="absolute end-2 top-1/2 -translate-y-1/2 px-3 py-1.5 bg-violet-600 hover:bg-violet-500 text-white text-sm font-medium rounded-xl transition cursor-pointer"
                                    >
                                        <span x-show="!copied">{{ __('messages.btn_copy') }}</span>
                                        <span x-show="copied">{{ __('messages.btn_copied') }}</span>
                                    </button>
                                </div>
                            </div>

                            {{-- Decryption key --}}
                            <div>
                                <label for="shareKeySplit" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2 transition-colors">
                                    {{ __('messages.share_key_label') }}
                                </label>
                                <div class="relative">
                                    <input
                                        id="shareKeySplit"
                                        type="text"
                                        readonly
                                        :value="shareKey"
                                        class="w-full px-4 py-3 pe-24 bg-gray-50 dark:bg-slate-900/50 border border-gray-500/80 dark:border-slate-500 rounded-xl text-gray-900 dark:text-white text-sm font-mono transition-colors"
                                    >
                                    <button
                                        type="button"
                                        @click="copyKeyToClipboard()"
                                        :aria-label="keyCopied ? '{{ __('messages.btn_copied') }}' : '{{ __('messages.btn_copy') }}'"
                                        class="absolute end-2 top-1/2 -translate-y-1/2 px-3 py-1.5 bg-violet-600 hover:bg-violet-500 text-white text-sm font-medium rounded-xl transition cursor-pointer"
                                    >
                                        <span x-show="!keyCopied">{{ __('messages.btn_copy') }}</span>
                                        <span x-show="keyCopied">{{ __('messages.btn_copied') }}</span>
                                    </button>
                                </div>
                            </div>

                            <div class="p-3 bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 rounded-xl transition-colors">
                                <p class="text-xs text-amber-700 dark:text-amber-300">
                                    <strong>{{ __('messages.label_important') }}</strong> {{ __('messages.split_mode_warning') }}
                                </p>
                                <p class="text-xs text-amber-700 dark:text-amber-300 mt-1" x-show="passphraseUsed">
                                    {{ __('messages.warning_passphrase_required') }}
                                </p>
                                <p class="text-xs text-amber-700 dark:text-amber-300 mt-1">
                                    <strong>{{ __('messages.label_good_to_know') }}</strong>
                                    <span x-show="!maxViews">{{ __('messages.warning_own_link_counts') }}</span>
                                    <span x-show="maxViews">{{ __('messages.warning_own_link_counts_limited') }}</span>
                                </p>
                            </div>
                        </div>

                        <div x-show="error" x-cloak role="alert" class="p-4 bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 rounded-xl transition-colors">
                            <p class="text-sm text-red-600 dark:text-red-300" x-text="error"></p>
                        </div>

                        {{-- QR Code section --}}
                        <div class="border-t border-gray-200 dark:border-slate-700/50 pt-4 mt-4">
                            <button
                                type="button"
                                @click="toggleQrCode()"
                                :aria-expanded="showQrCode"
                                aria-controls="qr-code-panel"
                                class="w-full flex items-center justify-center gap-2 py-2.5 text-sm text-gray-600 dark:text-slate-400 hover:text-violet-600 dark:hover:text-violet-400 transition cursor-pointer"
                            >
                                <x-icon.qr-code class="w-5 h-5" />
                                <span x-text="showQrCode ? '{{ __('messages.hide_qr_code') }}' : '{{ __('messages.show_qr_code') }}'">{{ __('messages.show_qr_code') }}</span>
                            </button>

                            <div id="qr-code-panel" x-show="showQrCode" x-collapse class="mt-4">
                                {{-- Standard mode: one QR code, link with key in fragment --}}
                                <div x-show="!shareKey" class="flex flex-col items-center gap-4">
                                    <div class="p-4 bg-white rounded-xl shadow-sm">
                                        <img :src="qrCodeDataUrl" alt="{{ __('messages.qr_code_alt') }}" width="256" height="256" class="w-64 h-64">
                                    </div>
                                    <button
                                        type="button"
                                        @click="downloadQrCode()"
                                        class="flex items-center gap-2 px-4 py-2 text-sm text-violet-600 dark:text-violet-400 hover:text-violet-700 dark:hover:text-violet-300 transition cursor-pointer"
                                    >
                                        <x-icon.download class="w-4 h-4" />
                                        {{ __('messages.download_qr_code') }}
                                    </button>
                                    <p class="text-xs text-gray-600 dark:text-slate-400 text-center">
                                        {{ __('messages.qr_code_hint') }}
                                    </p>
                                </div>

                                {{-- Split mode: link and key never share a QR code --}}
                                <div x-show="shareKey" class="flex flex-col items-center gap-4">
                                    <div class="grid grid-cols-2 gap-x-4 gap-y-2 w-full max-w-sm">
                                        <figure class="grid grid-rows-subgrid row-span-3 justify-items-center min-w-0">
                                            <figcaption id="qr-link-caption" class="text-sm font-medium text-gray-700 dark:text-slate-300 text-center hyphens-auto self-end">{{ __('messages.share_link_label') }}</figcaption>
                                            <div class="w-full p-2 sm:p-3 bg-white rounded-xl shadow-sm">
                                                <img :src="qrCodeDataUrl" alt="{{ __('messages.qr_code_alt') }}" width="160" height="160" class="w-full h-auto aspect-square">
                                            </div>
                                            <button
                                                type="button"
                                                @click="downloadQrCode()"
                                                aria-describedby="qr-link-caption"
                                                class="flex items-center gap-2 px-3 py-2 text-sm text-violet-600 dark:text-violet-400 hover:text-violet-700 dark:hover:text-violet-300 transition cursor-pointer"
                                            >
                                                <x-icon.download class="w-4 h-4" />
                                                {{ __('messages.btn_download') }}
                                            </button>
                                        </figure>
                                        <figure class="grid grid-rows-subgrid row-span-3 justify-items-center min-w-0">
                                            <figcaption id="qr-key-caption" class="text-sm font-medium text-gray-700 dark:text-slate-300 text-center hyphens-auto self-end">{{ __('messages.share_key_label') }}</figcaption>
                                            <div class="w-full p-2 sm:p-3 bg-white rounded-xl shadow-sm">
                                                <img :src="qrKeyDataUrl" alt="{{ __('messages.qr_code_key_alt') }}" width="160" height="160" class="w-full h-auto aspect-square">
                                            </div>
                                            <button
                                                type="button"
                                                @click="downloadQrKey()"
                                                aria-describedby="qr-key-caption"
                                                class="flex items-center gap-2 px-3 py-2 text-sm text-violet-600 dark:text-violet-400 hover:text-violet-700 dark:hover:text-violet-300 transition cursor-pointer"
                                            >
                                                <x-icon.download class="w-4 h-4" />
                                                {{ __('messages.btn_download') }}
                                            </button>
                                        </figure>
                                    </div>
                                    <p class="text-xs text-gray-600 dark:text-slate-400 text-center">
                                        {{ __('messages.qr_code_split_hint') }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <p x-show="creatorEmail" class="text-sm text-gray-600 dark:text-slate-400 text-center">
                            @php([$manageBefore, $manageAfter] = explode(':link', __('messages.success_admin_hint'), 2) + ['', ''])
                            {{ $manageBefore }}<a href="{{ route('admin.index') }}" target="_blank" rel="noopener" class="font-medium text-violet-600 dark:text-violet-400 underline underline-offset-2 hover:text-violet-700 dark:hover:text-violet-300">{{ __('messages.footer_manage') }}</a>{{ $manageAfter }}
                        </p>

                        <div class="space-y-3">
                            <p x-show="resetArmed" x-cloak id="reset-warning" role="status" class="p-3 text-xs text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 rounded-xl transition-colors">
                                {{ __('messages.reset_unshared_warning') }}
                            </p>
                            <button
                                type="button"
                                @click="requestReset()"
                                :aria-describedby="resetArmed ? 'reset-warning' : null"
                                class="w-full py-2.5 text-sm text-gray-500 dark:text-slate-400 hover:text-gray-900 dark:hover:text-white border border-gray-500/80 dark:border-slate-500 hover:border-gray-400 dark:hover:border-slate-500 rounded-xl transition cursor-pointer"
                            >
                                <span x-show="!resetArmed">{{ __('messages.btn_create_new') }}</span>
                                <span x-show="resetArmed" x-cloak>{{ __('messages.btn_create_new_confirm') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>
@endsection
