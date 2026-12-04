@php
    $projectsCount = (int) ($metrics['projects'] ?? 0);
    $saesCount = (int) ($metrics['saes'] ?? 0);
    $hoursCount = (int) ($metrics['hours'] ?? 0);
    $fundingAmount = $metrics['funding'] ?? '0 FCFA';
    $openOpportunitiesCount = (int) ($opportunitiesCount ?? 0);

    $saeLabel = $saesCount > 1 ? 'Structures SAE' : 'Structure SAE';
    $saeLowerLabel = $saesCount > 1 ? 'structures SAE' : 'structure SAE';
    $opportunityLowerLabel = $openOpportunitiesCount > 1 ? 'opportunités ouvertes' : 'opportunité ouverte';
    $opportunityBadgeLabel = $openOpportunitiesCount > 1 ? 'opportunités actives' : 'opportunité active';

    $heroProgram = $featuredPrograms->first();
    $heroOpportunity = $featuredOpportunities->first();
@endphp

<x-layouts.public :flush-footer="true">
    {{-- =====================================================================
         1. HERO ÉDITORIAL EN 2 COLONNES (FOND NUIT / INDIGO HUBS AFRICA)
         ===================================================================== --}}
    <section class="relative bg-[#0A1024] text-white overflow-hidden pt-12 pb-16 sm:pt-16 sm:pb-20 lg:pt-20 lg:pb-24">
        {{-- Halos subtils et trame géométrique --}}
        <div class="absolute inset-0 pointer-events-none overflow-hidden" aria-hidden="true">
            <div class="absolute -top-40 -left-32 w-[28rem] h-[28rem] bg-[#2F3284]/45 rounded-full blur-3xl"></div>
            <div class="absolute top-1/4 -right-32 w-[26rem] h-[26rem] bg-[#F8B81D]/12 rounded-full blur-3xl"></div>
            <div class="absolute -bottom-32 left-1/3 w-96 h-96 bg-[#0D9488]/12 rounded-full blur-3xl"></div>
            <div class="absolute inset-0 bg-[radial-gradient(#334155_1px,transparent_1px)] bg-[length:28px_28px] opacity-20"></div>
        </div>

        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-center">
                {{-- Colonne gauche : Proposition de valeur & Actions --}}
                <div class="lg:col-span-7 flex flex-col items-start gap-6">
                    <div class="inline-flex items-center gap-2.5 px-3.5 py-1.5 rounded-full bg-white/5 border border-[#F8B81D]/35 text-[#F8B81D] text-xs font-semibold backdrop-blur-md">
                        <span class="relative flex h-2 w-2 shrink-0" aria-hidden="true">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#F8B81D] opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-[#F8B81D]"></span>
                        </span>
                        <span>Réseau Panafricain des Structures d'Accompagnement</span>
                    </div>

                    <h1 class="text-3xl sm:text-5xl lg:text-[3.35rem] font-black tracking-tight leading-[1.1] text-white">
                        Faites grandir votre entreprise en Afrique,
                        <span class="text-[#F8B81D]">de l'idée au marché</span>
                    </h1>

                    <p class="text-base sm:text-lg text-slate-300 leading-relaxed max-w-2xl font-normal">
                        Hubs Africa connecte les entrepreneurs ambitieux, les structures d'accompagnement vérifiées (SAE) et des mentors engagés pour bâtir des entreprises solides, finançables et créatrices d'emplois.
                    </p>

                    {{-- 2 CTA principaux --}}
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3.5 w-full sm:w-auto pt-1">
                        <a href="{{ route('public.programmes') }}"
                            class="inline-flex items-center justify-center gap-2 px-7 py-3.5 rounded-xl bg-[#F8B81D] hover:bg-[#e5a510] text-slate-950 font-bold text-sm shadow-lg shadow-[#F8B81D]/20 transition duration-200 hover:-translate-y-0.5 focus:outline-none focus:ring-2 focus:ring-[#F8B81D] focus:ring-offset-2 focus:ring-offset-[#0A1024]">
                            <span>Découvrir les Programmes</span>
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </a>

                        <a href="{{ route('public.structures') }}"
                            class="inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl bg-white/5 hover:bg-white/10 text-white border border-white/15 hover:border-[#F8B81D]/50 font-semibold text-sm backdrop-blur-md transition duration-200 focus:outline-none focus:ring-2 focus:ring-white/40">
                            <span>Trouver une structure SAE</span>
                            <svg class="w-4 h-4 text-[#F8B81D] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5" />
                            </svg>
                        </a>
                    </div>

                    {{-- Mini preuve sociale cohérente avec $metrics & $opportunitiesCount --}}
                    <div class="pt-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-slate-300 border-t border-white/10 w-full">
                        <div class="flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-[#F8B81D]" aria-hidden="true"></span>
                            <span><strong class="text-white font-bold tabular-nums">{{ $projectsCount }}+</strong> startups accompagnées</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-[#4347A8]" aria-hidden="true"></span>
                            <span><strong class="text-white font-bold tabular-nums">{{ $saesCount }}</strong> {{ $saeLowerLabel }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-[#0D9488]" aria-hidden="true"></span>
                            <span><strong class="text-white font-bold tabular-nums">{{ $openOpportunitiesCount }}</strong> {{ $opportunityLowerLabel }}</span>
                        </div>
                    </div>
                </div>

                {{-- Colonne droite : Carte vitrine Écosystème en Direct --}}
                <div class="lg:col-span-5">
                    <div class="rounded-3xl bg-slate-900/85 border border-white/10 p-6 sm:p-7 shadow-2xl shadow-black/40 backdrop-blur-xl flex flex-col gap-5">
                        {{-- En-tête de la carte --}}
                        <div class="flex items-center justify-between gap-3 pb-4 border-b border-white/10">
                            <div class="min-w-0">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Observatoire Hubs Africa</p>
                                <h2 class="text-base font-extrabold text-white mt-0.5 truncate">L'écosystème en direct</h2>
                            </div>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-[#0D9488]/15 border border-[#0D9488]/40 text-[#5EEAD4] text-[11px] font-bold shrink-0">
                                <span class="w-1.5 h-1.5 rounded-full bg-[#0D9488]" aria-hidden="true"></span>
                                Données vérifiées
                            </span>
                        </div>

                        {{-- Grille 2x2 des indicateurs réels $metrics --}}
                        <div class="grid grid-cols-2 gap-3.5">
                            <div class="rounded-2xl bg-[#0A1024]/80 border border-white/10 p-4 flex flex-col gap-1">
                                <span class="text-2xl sm:text-3xl font-black text-[#F8B81D] tabular-nums leading-none">
                                    {{ $projectsCount }}+
                                </span>
                                <span class="text-xs font-bold text-white mt-1">Startups Accompagnées</span>
                                <span class="text-[11px] text-slate-400">Projets actifs suivis</span>
                            </div>

                            <div class="rounded-2xl bg-[#0A1024]/80 border border-white/10 p-4 flex flex-col gap-1">
                                <span class="text-2xl sm:text-3xl font-black text-white tabular-nums leading-none">
                                    {{ $saesCount }}
                                </span>
                                <span class="text-xs font-bold text-white mt-1">{{ $saeLabel }}</span>
                                <span class="text-[11px] text-slate-400">Incubateurs &amp; hubs</span>
                            </div>

                            <div class="rounded-2xl bg-[#0A1024]/80 border border-white/10 p-4 flex flex-col gap-1">
                                <span class="text-2xl sm:text-3xl font-black text-[#5EEAD4] tabular-nums leading-none">
                                    {{ $hoursCount }} h
                                </span>
                                <span class="text-xs font-bold text-white mt-1">Mentorat Dispensé</span>
                                <span class="text-[11px] text-slate-400">Séances certifiées</span>
                            </div>

                            <div class="rounded-2xl bg-[#0A1024]/80 border border-white/10 p-4 flex flex-col gap-1">
                                <span class="text-lg sm:text-xl font-black text-[#F8B81D] tabular-nums leading-tight truncate" title="{{ $fundingAmount }}">
                                    {{ $fundingAmount }}
                                </span>
                                <span class="text-xs font-bold text-white mt-1">Fonds Mobilisés</span>
                                <span class="text-[11px] text-slate-400">Subventions &amp; levées</span>
                            </div>
                        </div>

                        {{-- Aperçu en direct d'un programme ou d'une opportunité --}}
                        @if($heroProgram)
                            <a href="{{ $heroProgram->public_detail_url }}"
                                class="group rounded-2xl bg-[#2F3284]/35 hover:bg-[#2F3284]/55 border border-[#4347A8]/50 p-4 flex items-center justify-between gap-4 transition">
                                <div class="min-w-0 flex flex-col gap-1">
                                    <div class="flex items-center gap-2">
                                        <span class="px-2 py-0.5 rounded-md bg-[#F8B81D] text-slate-950 text-[10px] font-extrabold uppercase tracking-wide">
                                            Programme à la une
                                        </span>
                                        @if($heroProgram->sae)
                                            <span class="text-[11px] text-slate-300 truncate">{{ $heroProgram->sae->name }}</span>
                                        @endif
                                    </div>
                                    <p class="text-sm font-bold text-white group-hover:text-[#F8B81D] transition truncate">
                                        {{ $heroProgram->name }}
                                    </p>
                                </div>
                                <span class="w-9 h-9 rounded-xl bg-white/10 group-hover:bg-[#F8B81D] text-white group-hover:text-slate-950 flex items-center justify-center shrink-0 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                    </svg>
                                </span>
                            </a>
                        @elseif($heroOpportunity)
                            <a href="{{ route('public.opportunities.detail', $heroOpportunity->slug) }}"
                                class="group rounded-2xl bg-[#2F3284]/35 hover:bg-[#2F3284]/55 border border-[#4347A8]/50 p-4 flex items-center justify-between gap-4 transition">
                                <div class="min-w-0 flex flex-col gap-1">
                                    <span class="self-start px-2 py-0.5 rounded-md bg-[#0D9488] text-white text-[10px] font-extrabold uppercase tracking-wide">
                                        Opportunité ouverte
                                    </span>
                                    <p class="text-sm font-bold text-white group-hover:text-[#F8B81D] transition truncate">
                                        {{ $heroOpportunity->title }}
                                    </p>
                                </div>
                                <span class="w-9 h-9 rounded-xl bg-white/10 group-hover:bg-[#F8B81D] text-white group-hover:text-slate-950 flex items-center justify-center shrink-0 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                    </svg>
                                </span>
                            </a>
                        @else
                            <a href="{{ route('public.rejoindre') }}"
                                class="group rounded-2xl bg-[#2F3284]/35 hover:bg-[#2F3284]/55 border border-[#4347A8]/50 p-4 flex items-center justify-between gap-4 transition">
                                <div class="min-w-0 flex flex-col gap-0.5">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#F8B81D]">Démarrez dès aujourd'hui</span>
                                    <p class="text-sm font-bold text-white truncate">Sélectionnez votre profil sur Hubs Africa</p>
                                </div>
                                <span class="w-9 h-9 rounded-xl bg-white/10 group-hover:bg-[#F8B81D] text-white group-hover:text-slate-950 flex items-center justify-center shrink-0 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                    </svg>
                                </span>
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- =====================================================================
         2. BANDEAU DE RÉASSURANCE COMPACT (3 POINTS CLÉS)
         ===================================================================== --}}
    <section class="bg-[#2F3284] text-white border-y border-white/10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5 md:gap-8">
                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/15 text-[#F8B81D] flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                    </div>
                    <div class="flex flex-col gap-0.5">
                        <h3 class="text-sm font-extrabold text-white">Structures vérifiées</h3>
                        <p class="text-xs text-indigo-100/85 leading-relaxed">Incubateurs, accélérateurs et technopoles labellisés sur le continent.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/15 text-[#F8B81D] flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                    </div>
                    <div class="flex flex-col gap-0.5">
                        <h3 class="text-sm font-extrabold text-white">Accompagnement structuré</h3>
                        <p class="text-xs text-indigo-100/85 leading-relaxed">Diagnostics de maturité, mentorat individuel et validation des livrables.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/15 text-[#5EEAD4] flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                        </svg>
                    </div>
                    <div class="flex flex-col gap-0.5">
                        <h3 class="text-sm font-extrabold text-white">Impact mesuré</h3>
                        <p class="text-xs text-indigo-100/85 leading-relaxed">Indicateurs consolidés pour convaincre bailleurs, banques et investisseurs.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- =====================================================================
         3. RECHERCHE RAPIDE D'ANNUAIRE & « QUEL EST VOTRE BESOIN ? »
         ===================================================================== --}}
    <section class="bg-[#F8FAFC] py-14 sm:py-18 border-b border-slate-200/80">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col gap-14">

            {{-- Barre de recherche rapide connectée aux vrais filtres GET (/programmes?q=... & /opportunites?q=...) --}}
            <div x-data="{ scope: 'programmes' }"
                class="bg-white rounded-3xl border border-slate-200/90 shadow-lg shadow-slate-900/5 p-5 sm:p-6 flex flex-col gap-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-[#2F3284]" aria-hidden="true"></span>
                        <span class="text-xs font-extrabold uppercase tracking-wider text-slate-700">Recherche rapide dans l'écosystème</span>
                    </div>

                    {{-- Sélecteur de cible (Programmes / Opportunités) --}}
                    <div class="inline-flex p-1 rounded-xl bg-slate-100 border border-slate-200/80 self-start sm:self-auto" role="tablist" aria-label="Type de recherche">
                        <button type="button"
                            @click="scope = 'programmes'"
                            :aria-selected="scope === 'programmes'"
                            :class="scope === 'programmes' ? 'bg-[#2F3284] text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer">
                            Programmes
                        </button>
                        <button type="button"
                            @click="scope = 'opportunites'"
                            :aria-selected="scope === 'opportunites'"
                            :class="scope === 'opportunites' ? 'bg-[#2F3284] text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer">
                            Opportunités
                        </button>
                    </div>
                </div>

                {{-- Formulaire Programmes (paramètres GET réels : q, status) --}}
                <form x-show="scope === 'programmes'" action="{{ route('public.programmes') }}" method="GET"
                    class="grid grid-cols-1 md:grid-cols-12 gap-3">
                    <div class="md:col-span-6 relative">
                        <label for="home-search-programs" class="sr-only">Rechercher un programme ou une structure SAE</label>
                        <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input id="home-search-programs" type="search" name="q"
                            placeholder="Rechercher un programme, secteur, incubateur (ex. AgriTech, FinTech, Dakar...)"
                            class="w-full pl-10 pr-4 py-3 rounded-xl bg-slate-50 border border-slate-200 text-sm text-slate-900 placeholder:text-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2F3284] focus:border-[#2F3284] transition">
                    </div>

                    <div class="md:col-span-3">
                        <label for="home-status-programs" class="sr-only">Statut des candidatures</label>
                        <select id="home-status-programs" name="status"
                            class="w-full px-3.5 py-3 rounded-xl bg-slate-50 border border-slate-200 text-sm text-slate-700 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2F3284] focus:border-[#2F3284] transition">
                            <option value="open">Candidatures ouvertes</option>
                            <option value="all">Tous les programmes</option>
                        </select>
                    </div>

                    <div class="md:col-span-3">
                        <button type="submit"
                            class="w-full h-full px-5 py-3 rounded-xl bg-[#F8B81D] hover:bg-[#e5a510] text-slate-950 font-bold text-sm shadow-xs transition flex items-center justify-center gap-2 cursor-pointer">
                            <span>Rechercher</span>
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </button>
                    </div>
                </form>

                {{-- Formulaire Opportunités (paramètres GET réels : q, statut) --}}
                <form x-show="scope === 'opportunites'" x-cloak action="{{ route('public.opportunities') }}" method="GET"
                    class="grid grid-cols-1 md:grid-cols-12 gap-3">
                    <div class="md:col-span-6 relative">
                        <label for="home-search-opportunities" class="sr-only">Rechercher une opportunité ou un financement</label>
                        <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input id="home-search-opportunities" type="search" name="q"
                            placeholder="Subvention, concours, appel à projets, financement..."
                            class="w-full pl-10 pr-4 py-3 rounded-xl bg-slate-50 border border-slate-200 text-sm text-slate-900 placeholder:text-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2F3284] focus:border-[#2F3284] transition">
                    </div>

                    <div class="md:col-span-3">
                        <label for="home-status-opportunities" class="sr-only">Statut de l'opportunité</label>
                        <select id="home-status-opportunities" name="statut"
                            class="w-full px-3.5 py-3 rounded-xl bg-slate-50 border border-slate-200 text-sm text-slate-700 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2F3284] focus:border-[#2F3284] transition">
                            <option value="open">Opportunités ouvertes</option>
                            <option value="all">Toutes les opportunités</option>
                        </select>
                    </div>

                    <div class="md:col-span-3">
                        <button type="submit"
                            class="w-full h-full px-5 py-3 rounded-xl bg-[#2F3284] hover:bg-[#4347A8] text-white font-bold text-sm shadow-xs transition flex items-center justify-center gap-2 cursor-pointer">
                            <span>Trouver</span>
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </button>
                    </div>
                </form>

                {{-- Raccourcis directs --}}
                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 text-xs text-slate-500">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-slate-600">Accès rapides :</span>
                        <a href="{{ route('public.programmes', ['status' => 'open']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-[#2F3284]/10 text-slate-700 hover:text-[#2F3284] font-medium transition">
                            Cohortes ouvertes
                        </a>
                        <a href="{{ route('public.opportunities', ['statut' => 'open']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-[#2F3284]/10 text-slate-700 hover:text-[#2F3284] font-medium transition">
                            Appels à projets ({{ $openOpportunitiesCount }})
                        </a>
                        <a href="{{ route('public.outils') }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-[#2F3284]/10 text-slate-700 hover:text-[#2F3284] font-medium transition">
                            Boîte à outils
                        </a>
                    </div>
                    <a href="{{ route('public.structures') }}" class="font-bold text-[#2F3284] hover:text-[#e5a510] transition inline-flex items-center gap-1">
                        <span>Parcourir les {{ $saesCount }} {{ $saeLowerLabel }}</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            </div>

            {{-- Section « Quel est votre besoin ? » : 4 cartes parcours actionnables --}}
            <div class="flex flex-col gap-8">
                <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                    <div class="flex flex-col gap-2 max-w-2xl">
                        <span class="self-start inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-[#2F3284]/10 text-[#2F3284]">
                            Orientation Express
                        </span>
                        <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                            Quel est votre besoin aujourd'hui ?
                        </h2>
                        <p class="text-sm text-slate-600 leading-relaxed">
                            Choisissez votre objectif pour accéder immédiatement aux programmes, financements ou structures adaptés.
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                    {{-- 01 Lancer mon projet --}}
                    <a href="{{ route('public.programmes', ['status' => 'open']) }}"
                        class="group bg-white rounded-3xl p-6 border border-slate-200/90 hover:border-[#2F3284] shadow-xs hover:shadow-xl transition-all duration-300 flex flex-col justify-between gap-6 hover:-translate-y-1">
                        <div class="flex flex-col gap-4">
                            <div class="flex items-center justify-between">
                                <span class="w-11 h-11 rounded-2xl bg-[#2F3284] text-[#F8B81D] flex items-center justify-center shadow-xs group-hover:scale-105 transition-transform">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                    </svg>
                                </span>
                                <span class="text-xs font-black tracking-widest text-slate-300 group-hover:text-[#2F3284] transition">01</span>
                            </div>
                            <h3 class="text-base font-extrabold text-slate-900 group-hover:text-[#2F3284] transition">
                                Lancer mon projet
                            </h3>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Intégrez une cohorte d'idéation ou d'incubation pour valider votre marché et bâtir votre MVP.
                            </p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#2F3284] group-hover:text-[#e5a510] transition">
                            <span>Voir les programmes</span>
                            <svg class="w-3.5 h-3.5 transition-transform group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </span>
                    </a>

                    {{-- 02 Structurer & accélérer --}}
                    <a href="{{ route('public.rejoindre') }}"
                        class="group bg-white rounded-3xl p-6 border border-slate-200/90 hover:border-[#F8B81D] shadow-xs hover:shadow-xl transition-all duration-300 flex flex-col justify-between gap-6 hover:-translate-y-1">
                        <div class="flex flex-col gap-4">
                            <div class="flex items-center justify-between">
                                <span class="w-11 h-11 rounded-2xl bg-[#F8B81D] text-slate-950 flex items-center justify-center shadow-xs group-hover:scale-105 transition-transform">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                    </svg>
                                </span>
                                <span class="text-xs font-black tracking-widest text-slate-300 group-hover:text-[#e5a510] transition">02</span>
                            </div>
                            <h3 class="text-base font-extrabold text-slate-900 group-hover:text-[#2F3284] transition">
                                Structurer &amp; accélérer
                            </h3>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Formalisez votre gestion, suivez vos livrables et préparez votre croissance avec un espace dédié.
                            </p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#2F3284] group-hover:text-[#e5a510] transition">
                            <span>Choisir mon parcours</span>
                            <svg class="w-3.5 h-3.5 transition-transform group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </span>
                    </a>

                    {{-- 03 Trouver un financement / opportunité --}}
                    <a href="{{ route('public.opportunities') }}"
                        class="group bg-white rounded-3xl p-6 border border-slate-200/90 hover:border-[#0D9488] shadow-xs hover:shadow-xl transition-all duration-300 flex flex-col justify-between gap-6 hover:-translate-y-1">
                        <div class="flex flex-col gap-4">
                            <div class="flex items-center justify-between">
                                <span class="w-11 h-11 rounded-2xl bg-[#0D9488] text-white flex items-center justify-center shadow-xs group-hover:scale-105 transition-transform">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </span>
                                <span class="text-xs font-black tracking-widest text-slate-300 group-hover:text-[#0D9488] transition">03</span>
                            </div>
                            <h3 class="text-base font-extrabold text-slate-900 group-hover:text-[#2F3284] transition">
                                Trouver un financement
                            </h3>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Accédez aux appels à projets, subventions, concours et opportunités publiées sur la plateforme.
                            </p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#2F3284] group-hover:text-[#0D9488] transition">
                            <span>Explorer les opportunités</span>
                            <svg class="w-3.5 h-3.5 transition-transform group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </span>
                    </a>

                    {{-- 04 Trouver un incubateur / coach --}}
                    <a href="{{ route('public.structures') }}"
                        class="group bg-white rounded-3xl p-6 border border-slate-200/90 hover:border-[#4347A8] shadow-xs hover:shadow-xl transition-all duration-300 flex flex-col justify-between gap-6 hover:-translate-y-1">
                        <div class="flex flex-col gap-4">
                            <div class="flex items-center justify-between">
                                <span class="w-11 h-11 rounded-2xl bg-[#4347A8] text-white flex items-center justify-center shadow-xs group-hover:scale-105 transition-transform">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                </span>
                                <span class="text-xs font-black tracking-widest text-slate-300 group-hover:text-[#4347A8] transition">04</span>
                            </div>
                            <h3 class="text-base font-extrabold text-slate-900 group-hover:text-[#2F3284] transition">
                                Trouver un incubateur / coach
                            </h3>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Identifiez une structure d'accompagnement proche de vous et bénéficiez de son réseau de mentors.
                            </p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#2F3284] group-hover:text-[#4347A8] transition">
                            <span>Consulter l'annuaire SAE</span>
                            <svg class="w-3.5 h-3.5 transition-transform group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    {{-- =====================================================================
         4. PROGRAMMES D'ACCOMPAGNEMENT OUVERTS ($featuredPrograms)
         ===================================================================== --}}
    <section class="bg-white py-16 sm:py-20 border-b border-slate-200/80">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col gap-10">
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                <div class="flex flex-col gap-2 max-w-2xl">
                    <span class="self-start inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-amber-50 text-[#2F3284] border border-amber-200">
                        Appels à Candidatures
                    </span>
                    <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                        Programmes d'Accompagnement Ouverts
                    </h2>
                    <p class="text-sm text-slate-600 leading-relaxed">
                        Postulez directement aux cohortes opérées par les incubateurs et accélérateurs membres du réseau.
                    </p>
                </div>

                <a href="{{ route('public.programmes') }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 hover:border-[#2F3284] text-xs font-bold text-[#2F3284] hover:bg-[#2F3284]/5 transition self-start md:self-auto shrink-0">
                    <span>Voir tous les programmes</span>
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                    </svg>
                </a>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 sm:gap-8">
                @forelse($featuredPrograms as $p)
                    <article class="group bg-white rounded-3xl border border-slate-200/90 shadow-xs hover:shadow-xl hover:border-[#F8B81D]/70 transition-all duration-300 flex flex-col justify-between overflow-hidden hover:-translate-y-1">
                        {{-- Visuel ou bandeau institutionnel équilibré --}}
                        @if($p->image_url)
                            <div class="relative h-48 w-full overflow-hidden bg-slate-950 group/img cursor-pointer"
                                x-data
                                data-image-url="{{ $p->image_url }}"
                                data-image-title="{{ $p->name }}"
                                @click.prevent.stop="$dispatch('open-image-lightbox', { url: $el.dataset.imageUrl, title: $el.dataset.imageTitle })"
                                role="button"
                                tabindex="0"
                                @keydown.enter.prevent.stop="$dispatch('open-image-lightbox', { url: $el.dataset.imageUrl, title: $el.dataset.imageTitle })"
                                title="Cliquer pour afficher l'affiche en plein écran">
                                <img src="{{ $p->image_url }}" alt=""
                                    class="absolute inset-0 w-full h-full object-cover blur-md scale-110 opacity-40 pointer-events-none select-none"
                                    aria-hidden="true">
                                <img src="{{ $p->image_url }}" alt="{{ $p->name }}"
                                    class="relative z-10 w-full h-full object-contain p-2 transition-transform duration-500 group-hover/img:scale-105">
                                <div class="absolute inset-0 z-10 bg-linear-to-t from-slate-950/75 via-transparent to-transparent pointer-events-none"></div>

                                <div class="absolute top-3 left-3 right-3 z-20 flex items-center justify-between gap-2 pointer-events-none">
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-[#F8B81D] text-slate-950 shadow-xs">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-950" aria-hidden="true"></span>
                                        Candidatures ouvertes
                                    </span>
                                    @if($p->level)
                                        <span class="text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 bg-white/95 text-[#2F3284] rounded-lg shadow-xs">
                                            {{ $p->level->name }}
                                        </span>
                                    @endif
                                </div>

                                <div class="absolute bottom-2.5 right-2.5 z-20 opacity-0 group-hover/img:opacity-100 transition-opacity">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-950/85 text-white text-[11px] font-semibold backdrop-blur-md border border-white/20">
                                        Agrandir
                                    </span>
                                </div>
                            </div>
                        @else
                            <div class="relative h-32 w-full bg-linear-to-br from-[#2F3284] via-[#25286B] to-[#0A1024] p-5 flex flex-col justify-between overflow-hidden">
                                <div class="absolute -right-8 -bottom-8 w-32 h-32 rounded-full bg-[#F8B81D]/15 blur-2xl pointer-events-none" aria-hidden="true"></div>
                                <div class="flex items-center justify-between gap-2 relative z-10">
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-[#F8B81D] text-slate-950">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-950" aria-hidden="true"></span>
                                        Candidatures ouvertes
                                    </span>
                                    @if($p->level)
                                        <span class="text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 bg-white/15 text-white border border-white/15 rounded-lg">
                                            {{ $p->level->name }}
                                        </span>
                                    @endif
                                </div>
                                <div class="relative z-10 text-[11px] font-semibold text-indigo-100/90 truncate">
                                    {{ $p->sae?->name ?: 'Programme Hubs Africa' }}
                                </div>
                            </div>
                        @endif

                        {{-- Corps de la carte --}}
                        <div class="p-6 flex flex-col gap-3.5 grow">
                            <h3 class="text-lg font-extrabold text-slate-900 group-hover:text-[#2F3284] transition line-clamp-2 leading-snug">
                                <a href="{{ $p->public_detail_url }}">
                                    {{ $p->name }}
                                </a>
                            </h3>

                            <p class="text-xs text-slate-600 line-clamp-3 leading-relaxed">
                                {{ strip_tags($p->description ?: 'Accompagnement structuré combinant coaching individuel, ateliers pratiques et préparation à l\'investissement.') }}
                            </p>

                            <div class="mt-auto pt-3.5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <svg class="w-4 h-4 text-[#2F3284] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5" />
                                    </svg>
                                    <span class="truncate font-semibold text-slate-700">{{ $p->sae?->name ?: 'Hubs Africa' }}</span>
                                </div>
                                @if($p->registration_end)
                                    <span class="text-[11px] font-semibold text-slate-500 shrink-0">
                                        Clôture : {{ $p->registration_end->format('d/m/Y') }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        {{-- Pied de carte --}}
                        <div class="px-6 py-3.5 border-t border-slate-100 bg-slate-50/80 flex items-center justify-between gap-3">
                            <a href="{{ $p->public_detail_url }}"
                                class="text-xs font-bold text-slate-600 hover:text-[#2F3284] transition">
                                Détails &amp; critères
                            </a>
                            <a href="{{ $p->public_apply_url }}"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#F8B81D] hover:bg-[#e5a510] text-slate-950 font-bold text-xs shadow-xs transition">
                                <span>Candidater</span>
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                </svg>
                            </a>
                        </div>
                    </article>
                @empty
                    <div class="col-span-full bg-slate-50 rounded-3xl p-10 text-center border border-dashed border-slate-300 flex flex-col items-center gap-3">
                        <p class="text-sm font-semibold text-slate-700">Aucun programme ouvert n'est mis en avant pour le moment.</p>
                        <a href="{{ route('public.programmes') }}"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2F3284] text-white text-xs font-bold hover:bg-[#4347A8] transition">
                            <span>Consulter l'ensemble du catalogue</span>
                        </a>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    {{-- =====================================================================
         5. OPPORTUNITÉS & FINANCEMENTS ($featuredOpportunities)
         ===================================================================== --}}
    <section class="bg-[#F8FAFC] py-16 sm:py-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col gap-10">
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                <div class="flex flex-col gap-2 max-w-2xl">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-[#0D9488]/10 text-[#0D9488] border border-[#0D9488]/20">
                            Appels à Projets &amp; Financements
                        </span>
                        @if($openOpportunitiesCount > 0)
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-white text-slate-700 border border-slate-200 tabular-nums">
                                {{ $openOpportunitiesCount }} {{ $opportunityBadgeLabel }}
                            </span>
                        @endif
                    </div>
                    <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                        Dernières Opportunités Publiées
                    </h2>
                    <p class="text-sm text-slate-600 leading-relaxed">
                        Subventions, concours, défis sectoriels et partenariats stratégiques relayés par les structures du réseau.
                    </p>
                </div>

                <a href="{{ route('public.opportunities') }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:border-[#2F3284] text-xs font-bold text-[#2F3284] transition self-start md:self-auto shrink-0">
                    <span>Toutes les opportunités</span>
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                    </svg>
                </a>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 sm:gap-8">
                @forelse($featuredOpportunities as $opp)
                    @php
                        $daysLeft = $opp->daysRemaining();
                    @endphp
                    <article class="group bg-white rounded-3xl border border-slate-200/90 shadow-xs hover:shadow-xl hover:border-[#0D9488]/60 transition-all duration-300 flex flex-col justify-between overflow-hidden hover:-translate-y-1">
                        @if($opp->image_url)
                            <div class="relative h-48 w-full overflow-hidden bg-slate-950 group/img cursor-pointer"
                                x-data
                                data-image-url="{{ $opp->image_url }}"
                                data-image-title="{{ $opp->title }}"
                                @click.prevent.stop="$dispatch('open-image-lightbox', { url: $el.dataset.imageUrl, title: $el.dataset.imageTitle })"
                                role="button"
                                tabindex="0"
                                @keydown.enter.prevent.stop="$dispatch('open-image-lightbox', { url: $el.dataset.imageUrl, title: $el.dataset.imageTitle })"
                                title="Cliquer pour afficher l'affiche en plein écran">
                                <img src="{{ $opp->image_url }}" alt=""
                                    class="absolute inset-0 w-full h-full object-cover blur-md scale-110 opacity-40 pointer-events-none select-none"
                                    aria-hidden="true">
                                <img src="{{ $opp->image_url }}" alt="{{ $opp->title }}"
                                    class="relative z-10 w-full h-full object-contain p-2 transition-transform duration-500 group-hover/img:scale-105">
                                <div class="absolute inset-0 z-10 bg-linear-to-t from-slate-950/75 via-transparent to-transparent pointer-events-none"></div>

                                <div class="absolute top-3 left-3 right-3 z-20 flex items-center justify-between gap-2 pointer-events-none">
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-[#0D9488] text-white shadow-xs">
                                        <span class="w-1.5 h-1.5 rounded-full bg-white" aria-hidden="true"></span>
                                        Ouvert
                                    </span>
                                    @if($opp->deadline)
                                        <span class="text-[11px] font-bold text-white bg-slate-950/85 px-2.5 py-1 rounded-lg backdrop-blur-md">
                                            @if($daysLeft === 0)
                                                Clôture aujourd'hui
                                            @elseif($daysLeft !== null && $daysLeft > 0)
                                                J-{{ $daysLeft }}
                                            @else
                                                {{ $opp->deadline->format('d/m/Y') }}
                                            @endif
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @else
                            <div class="relative h-28 w-full bg-linear-to-r from-[#0F766E] via-[#0D9488] to-[#2F3284] p-5 flex flex-col justify-between overflow-hidden">
                                <div class="flex items-center justify-between gap-2 relative z-10">
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-white/20 text-white border border-white/20 backdrop-blur-xs">
                                        <span class="w-1.5 h-1.5 rounded-full bg-[#F8B81D]" aria-hidden="true"></span>
                                        Ouvert
                                    </span>
                                    @if($opp->deadline)
                                        <span class="text-[11px] font-bold text-white bg-slate-950/40 px-2.5 py-1 rounded-lg">
                                            @if($daysLeft === 0)
                                                Clôture aujourd'hui
                                            @elseif($daysLeft !== null && $daysLeft > 0)
                                                J-{{ $daysLeft }}
                                            @else
                                                {{ $opp->deadline->format('d/m/Y') }}
                                            @endif
                                        </span>
                                    @endif
                                </div>
                                <div class="text-[11px] font-semibold text-white/90 truncate relative z-10">
                                    {{ $opp->sae?->name ?: 'Réseau Hubs Africa' }}
                                </div>
                            </div>
                        @endif

                        <div class="p-6 flex flex-col gap-3.5 grow">
                            <h3 class="text-lg font-extrabold text-slate-900 group-hover:text-[#2F3284] transition line-clamp-2 leading-snug">
                                <a href="{{ route('public.opportunities.detail', $opp->slug) }}">
                                    {{ $opp->title }}
                                </a>
                            </h3>

                            @if(!empty($opp->sectors))
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach(array_slice($opp->sectors, 0, 2) as $sect)
                                        <span class="px-2.5 py-0.5 rounded-lg text-[11px] font-semibold bg-[#2F3284]/10 text-[#2F3284]">
                                            {{ $sect }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif

                            <p class="text-xs text-slate-600 line-clamp-3 leading-relaxed">
                                {{ strip_tags($opp->details) }}
                            </p>

                            <div class="mt-auto pt-3.5 border-t border-slate-100 flex items-center justify-between gap-2 text-xs text-slate-500">
                                <span class="truncate font-semibold text-slate-700">{{ $opp->sae?->name ?: 'Hubs Africa' }}</span>
                                @if($opp->deadline)
                                    <span class="text-[11px] font-medium text-slate-500 shrink-0">{{ $opp->deadline->format('d/m/Y') }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="px-6 py-3.5 border-t border-slate-100 bg-slate-50/80 flex items-center justify-between gap-3">
                            <a href="{{ route('public.opportunities.detail', $opp->slug) }}"
                                class="text-xs font-bold text-slate-600 hover:text-[#2F3284] transition">
                                Détails
                            </a>
                            @if($opp->apply_url)
                                <a href="{{ $opp->apply_url }}" target="_blank" rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#F8B81D] hover:bg-[#e5a510] text-slate-950 font-bold text-xs shadow-xs transition">
                                    <span>Postuler</span>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                    </svg>
                                </a>
                            @else
                                <a href="{{ route('public.opportunities.detail', $opp->slug) }}"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2F3284] hover:bg-[#4347A8] text-white font-bold text-xs transition">
                                    <span>Consulter</span>
                                </a>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="col-span-full bg-white rounded-3xl p-10 text-center border border-dashed border-slate-300 flex flex-col items-center gap-3">
                        <p class="text-sm font-semibold text-slate-700">De nouveaux appels à projets seront publiés prochainement.</p>
                        <a href="{{ route('public.opportunities') }}"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2F3284] text-white text-xs font-bold hover:bg-[#4347A8] transition">
                            <span>Voir toutes les opportunités</span>
                        </a>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    {{-- =====================================================================
         6. STRUCTURES PHARES ($featuredSaes) — FOND SOMBRE INDIGO / NUIT
         ===================================================================== --}}
    <section class="relative bg-[#0A1024] text-white py-16 sm:py-20 overflow-hidden border-y border-slate-800/80">
        <div class="absolute inset-0 pointer-events-none overflow-hidden" aria-hidden="true">
            <div class="absolute -top-24 right-1/4 w-96 h-96 bg-[#2F3284]/35 rounded-full blur-3xl"></div>
            <div class="absolute -bottom-24 left-1/4 w-80 h-80 bg-[#F8B81D]/10 rounded-full blur-3xl"></div>
        </div>

        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10 flex flex-col gap-10">
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                <div class="flex flex-col gap-2 max-w-2xl">
                    <span class="self-start inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-[#F8B81D]/15 text-[#F8B81D] border border-[#F8B81D]/30">
                        Réseau Panafricain
                    </span>
                    <h2 class="text-2xl sm:text-3xl font-black text-white tracking-tight">
                        Structures d'Accompagnement Phares
                    </h2>
                    <p class="text-sm text-slate-300 leading-relaxed">
                        Des incubateurs, accélérateurs et technopoles implantés au plus près des entrepreneurs dans chaque écosystème local.
                    </p>
                </div>

                <a href="{{ route('public.structures') }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white/5 hover:bg-white/10 border border-white/15 hover:border-[#F8B81D]/50 text-xs font-bold text-white transition self-start md:self-auto shrink-0">
                    <span>Annuaire complet ({{ $saesCount }})</span>
                    <svg class="w-3.5 h-3.5 text-[#F8B81D]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                    </svg>
                </a>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 sm:gap-6">
                @forelse($featuredSaes as $sae)
                    <article class="group rounded-2xl bg-slate-900/80 hover:bg-slate-900 border border-white/10 hover:border-[#F8B81D]/50 p-6 transition-all duration-300 flex flex-col justify-between gap-5 hover:-translate-y-1">
                        <div class="flex items-start gap-4">
                            @if($sae->logo_url)
                                <img src="{{ $sae->logo_url }}" alt="{{ $sae->name }}"
                                    class="w-13 h-13 rounded-xl object-contain bg-white p-1.5 shrink-0 border border-white/20 shadow-xs">
                            @else
                                <div class="w-13 h-13 rounded-xl bg-[#2F3284] text-[#F8B81D] font-black flex items-center justify-center text-base shrink-0 border border-[#4347A8]">
                                    {{ mb_strtoupper(mb_substr($sae->name, 0, 2)) }}
                                </div>
                            @endif

                            <div class="min-w-0 flex-1 flex flex-col gap-1.5">
                                <h3 class="font-extrabold text-sm sm:text-base text-white group-hover:text-[#F8B81D] transition truncate">
                                    {{ $sae->name }}
                                </h3>
                                <div class="flex items-center gap-1.5 text-xs text-slate-400">
                                    <svg class="w-3.5 h-3.5 text-[#F8B81D] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    <span class="truncate">{{ $sae->provenance_label !== 'Non renseigné' ? $sae->provenance_label : ($sae->address ?: 'Pôle d\'innovation régional') }}</span>
                                </div>
                            </div>
                        </div>

                        @if($sae->types->isNotEmpty())
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($sae->types->take(2) as $type)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold bg-[#2F3284]/60 text-indigo-100 border border-[#4347A8]/50">
                                        {{ $type->name }}
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        <div class="pt-4 border-t border-white/10 flex items-center justify-between">
                            <a href="{{ route('public.structure.detail', $sae->id) }}"
                                class="inline-flex items-center gap-1.5 text-xs font-bold text-[#F8B81D] hover:text-amber-300 transition">
                                <span>Voir la fiche SAE</span>
                                <svg class="w-3.5 h-3.5 transition-transform group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                </svg>
                            </a>
                        </div>
                    </article>
                @empty
                    <div class="col-span-full rounded-2xl bg-slate-900/70 border border-dashed border-slate-700 p-10 text-center">
                        <p class="text-sm text-slate-300">Les structures partenaires apparaîtront ici dès leur référencement.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    {{-- =====================================================================
         7. COMMENT ÇA MARCHE ? (4 ÉTAPES RELIÉES — PALETTE COHÉRENTE)
         ===================================================================== --}}
    <section id="impact" class="bg-white py-16 sm:py-22 border-b border-slate-200/80">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col gap-12">
            <div class="text-center max-w-2xl mx-auto flex flex-col items-center gap-2.5">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-[#2F3284]/10 text-[#2F3284]">
                    Comment ça marche ?
                </span>
                <h2 class="text-2xl sm:text-4xl font-black text-slate-900 tracking-tight">
                    Un parcours clair, de la candidature au financement
                </h2>
                <p class="text-sm text-slate-600 leading-relaxed">
                    Quatre étapes structurées pour transformer votre projet en une entreprise pérenne et prête pour l'investissement.
                </p>
            </div>

            <div class="relative">
                {{-- Ligne de connexion visuelle sur desktop --}}
                <div class="hidden lg:block absolute top-11 left-[12%] right-[12%] h-0.5 bg-linear-to-r from-[#2F3284]/25 via-[#F8B81D]/60 to-[#0D9488]/40" aria-hidden="true"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 sm:gap-8 relative z-10">
                    {{-- Étape 01 --}}
                    <div class="bg-[#F8FAFC] rounded-3xl p-6 sm:p-7 border border-slate-200/90 flex flex-col gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-[#2F3284] text-[#F8B81D] font-black text-sm flex items-center justify-center shadow-sm">
                            01
                        </div>
                        <h3 class="text-base font-extrabold text-slate-900">Choisissez votre programme</h3>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            Identifiez la cohorte d'incubation ou d'accélération et la structure SAE alignées avec votre stade de maturité.
                        </p>
                    </div>

                    {{-- Étape 02 --}}
                    <div class="bg-[#F8FAFC] rounded-3xl p-6 sm:p-7 border border-slate-200/90 flex flex-col gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-[#4347A8] text-white font-black text-sm flex items-center justify-center shadow-sm">
                            02
                        </div>
                        <h3 class="text-base font-extrabold text-slate-900">Déposez votre candidature</h3>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            Complétez votre dossier en ligne en quelques minutes et suivez son évaluation directement depuis votre portail.
                        </p>
                    </div>

                    {{-- Étape 03 --}}
                    <div class="bg-[#F8FAFC] rounded-3xl p-6 sm:p-7 border border-slate-200/90 flex flex-col gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-[#F8B81D] text-slate-950 font-black text-sm flex items-center justify-center shadow-sm">
                            03
                        </div>
                        <h3 class="text-base font-extrabold text-slate-900">Structurez avec un mentor</h3>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            Réalisez votre diagnostic d'entrée, planifiez vos séances de coaching et validez vos livrables clés étape par étape.
                        </p>
                    </div>

                    {{-- Étape 04 --}}
                    <div class="bg-[#F8FAFC] rounded-3xl p-6 sm:p-7 border border-slate-200/90 flex flex-col gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-[#0D9488] text-white font-black text-sm flex items-center justify-center shadow-sm">
                            04
                        </div>
                        <h3 class="text-base font-extrabold text-slate-900">Accédez aux financements</h3>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            Valorisez votre progression mesurée auprès des bailleurs, investisseurs et partenaires commerciaux du réseau.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- =====================================================================
         8. BANDEAU DOUBLE-ENTRÉE : VOUS ÊTES UNE SAE OU UN COACH ?
         ===================================================================== --}}
    <section class="bg-[#F8FAFC] py-16 sm:py-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col gap-10">
            <div class="text-center max-w-2xl mx-auto flex flex-col items-center gap-2.5">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-[#2F3284]/10 text-[#2F3284]">
                    Acteurs de l'Accompagnement
                </span>
                <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                    Vous êtes une SAE ou un Coach ?
                </h2>
                <p class="text-sm text-slate-600 leading-relaxed">
                    Hubs Africa met à votre disposition des espaces métiers dédiés pour professionnaliser le suivi et démultiplier votre impact.
                </p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 sm:gap-8">
                {{-- Carte Espace SAE --}}
                <div class="relative rounded-3xl bg-linear-to-br from-[#2F3284] via-[#25286B] to-[#151842] text-white p-8 sm:p-10 shadow-xl overflow-hidden flex flex-col justify-between gap-8">
                    <div class="absolute -top-20 -right-20 w-64 h-64 bg-[#F8B81D]/15 rounded-full blur-3xl pointer-events-none" aria-hidden="true"></div>

                    <div class="relative z-10 flex flex-col gap-5">
                        <span class="self-start inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[#F8B81D] text-xs font-bold uppercase tracking-wider">
                            Espace Structure (SAE)
                        </span>
                        <h3 class="text-2xl font-black tracking-tight leading-snug">
                            Pilotez vos cohortes et mesurez votre impact en temps réel
                        </h3>
                        <p class="text-sm text-indigo-100/85 leading-relaxed">
                            Digitalisez vos appels à candidatures, coordonnez vos promotions et produisez des rapports d'impact prêts pour vos bailleurs.
                        </p>

                        <ul class="flex flex-col gap-2.5 text-xs sm:text-sm text-indigo-100">
                            <li class="flex items-center gap-2.5">
                                <span class="w-5 h-5 rounded-full bg-[#F8B81D]/20 text-[#F8B81D] flex items-center justify-center shrink-0">✓</span>
                                <span>Publication de programmes, formulaires et sélection des candidats</span>
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="w-5 h-5 rounded-full bg-[#F8B81D]/20 text-[#F8B81D] flex items-center justify-center shrink-0">✓</span>
                                <span>Suivi des séances de coaching, livrables et jalons de maturité</span>
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="w-5 h-5 rounded-full bg-[#F8B81D]/20 text-[#F8B81D] flex items-center justify-center shrink-0">✓</span>
                                <span>Tableaux de bord analytiques et exports institutionnels</span>
                            </li>
                        </ul>
                    </div>

                    <div class="relative z-10 flex flex-wrap items-center gap-4 pt-2">
                        <a href="{{ route('public.rejoindre') }}"
                            class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-[#F8B81D] hover:bg-[#e5a510] text-slate-950 font-bold text-xs sm:text-sm shadow-md transition">
                            <span>Rejoindre en tant que SAE</span>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </a>
                        <a href="/sae" class="text-xs font-bold text-indigo-200 hover:text-[#F8B81D] transition">
                            Accéder à l'Espace SAE &rarr;
                        </a>
                    </div>
                </div>

                {{-- Carte Espace Coach & Mentor --}}
                <div class="rounded-3xl bg-white border border-slate-200/90 p-8 sm:p-10 shadow-sm flex flex-col justify-between gap-8">
                    <div class="flex flex-col gap-5">
                        <span class="self-start inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#0D9488]/10 border border-[#0D9488]/25 text-[#0D9488] text-xs font-bold uppercase tracking-wider">
                            Espace Coach &amp; Mentor
                        </span>
                        <h3 class="text-2xl font-black text-slate-900 tracking-tight leading-snug">
                            Mettez votre expertise au service des entrepreneurs africains
                        </h3>
                        <p class="text-sm text-slate-600 leading-relaxed">
                            Rejoignez le vivier de mentors des structures partenaires et accompagnez des projets à fort potentiel avec des outils dédiés.
                        </p>

                        <ul class="flex flex-col gap-2.5 text-xs sm:text-sm text-slate-700">
                            <li class="flex items-center gap-2.5">
                                <span class="w-5 h-5 rounded-full bg-[#0D9488]/15 text-[#0D9488] flex items-center justify-center shrink-0">✓</span>
                                <span>Candidature simplifiée auprès des structures SAE du réseau</span>
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="w-5 h-5 rounded-full bg-[#0D9488]/15 text-[#0D9488] flex items-center justify-center shrink-0">✓</span>
                                <span>Agenda, comptes-rendus de séances et traçabilité des heures</span>
                            </li>
                            <li class="flex items-center gap-2.5">
                                <span class="w-5 h-5 rounded-full bg-[#0D9488]/15 text-[#0D9488] flex items-center justify-center shrink-0">✓</span>
                                <span>Évaluation des livrables et suivi des recommandations</span>
                            </li>
                        </ul>
                    </div>

                    <div class="flex flex-wrap items-center gap-4 pt-2">
                        <a href="{{ route('public.coach.join') }}"
                            class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-[#2F3284] hover:bg-[#4347A8] text-white font-bold text-xs sm:text-sm shadow-sm transition">
                            <span>Postuler comme Coach</span>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </a>
                        <a href="/coach" class="text-xs font-bold text-[#2F3284] hover:text-[#e5a510] transition">
                            Accéder à l'Espace Coach &rarr;
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- =====================================================================
         9. CTA FINAL HARMONIEUX (SE FOND PROPREMENT DANS LE FOOTER SOMBRE)
         ===================================================================== --}}
    <section class="relative bg-linear-to-b from-[#1A1D52] via-[#0F1336] to-slate-950 text-white pt-16 pb-16 sm:pt-20 sm:pb-20 overflow-hidden border-t border-white/10">
        <div class="absolute inset-0 pointer-events-none overflow-hidden" aria-hidden="true">
            <div class="absolute -top-24 left-1/2 -translate-x-1/2 w-[36rem] h-64 bg-[#F8B81D]/12 rounded-full blur-3xl"></div>
        </div>

        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center relative z-10 flex flex-col items-center gap-6">
            <span class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-white/10 border border-[#F8B81D]/35 text-[#F8B81D] text-xs font-bold uppercase tracking-wider">
                <span class="w-1.5 h-1.5 rounded-full bg-[#F8B81D]" aria-hidden="true"></span>
                Prêt à démarrer ?
            </span>

            <h2 class="text-2xl sm:text-4xl font-black tracking-tight text-white leading-tight">
                Rejoignez le réseau panafricain Hubs Africa
            </h2>

            <p class="text-sm sm:text-base text-slate-300 leading-relaxed max-w-2xl">
                Porteur de projet, structure d'accompagnement ou mentor expérimenté : sélectionnez votre profil et accédez dès maintenant aux programmes et opportunités du continent.
            </p>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-center gap-3.5 w-full sm:w-auto pt-2">
                <a href="{{ route('public.rejoindre') }}"
                    class="inline-flex items-center justify-center gap-2 px-8 py-3.5 rounded-xl bg-[#F8B81D] hover:bg-[#e5a510] text-slate-950 font-bold text-sm shadow-lg shadow-[#F8B81D]/20 transition hover:-translate-y-0.5">
                    <span>Choisir mon profil</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                    </svg>
                </a>

                <a href="{{ route('public.programmes') }}"
                    class="inline-flex items-center justify-center gap-2 px-7 py-3.5 rounded-xl bg-white/5 hover:bg-white/10 text-white border border-white/15 hover:border-[#F8B81D]/45 font-semibold text-sm transition">
                    <span>Explorer les programmes</span>
                </a>
            </div>
        </div>
    </section>
</x-layouts.public>
