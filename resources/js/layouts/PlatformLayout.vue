<script setup>
import { computed, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import LogoutButton from '@/components/LogoutButton.vue';

const page = usePage();
const user = computed(() => page.props.auth?.user || null);
const wasteStatisticsOnly = computed(() => user.value?.role !== 'admin' && user.value?.module_accesses?.waste === 'viewer');
const accountRoleLabel = computed(() => user.value?.role === 'admin'
    ? 'Sistem Yöneticisi'
    : isTmgdPage.value && user.value?.module_accesses?.tmgd === 'coordinator' ? 'TMGD Koordinatörü'
        : wasteStatisticsOnly.value ? 'Atık İstatistikleri' : 'Kullanıcı');
const isModuleSelectionPage = computed(() => page.url.split('?')[0] === '/moduller');
const isManagementPage = computed(() => ['/yonetim/kullanicilar', '/yonetim/kayit-sureleri'].includes(page.url.split('?')[0].replace(/\/$/, '')));
const isWriteTimingPage = computed(() => page.url.split('?')[0].replace(/\/$/, '') === '/yonetim/kayit-sureleri');
const isWastePage = computed(() => page.url.startsWith('/atik-takip'));
const isOfferPage = computed(() => page.url.startsWith('/teklif-takip'));
const isTmgdPage = computed(() => page.url.startsWith('/tmgd-takip'));
const isAccountingPage = computed(() => page.url.startsWith('/muhasebe'));
const pageTitle = computed(() => isModuleSelectionPage.value ? 'Modül Seçimi' : isWriteTimingPage.value ? 'Kayıt Süreleri' : isWastePage.value ? 'Atık Takip' : isOfferPage.value ? 'Teklif Takip' : isTmgdPage.value ? 'TMGD Takip' : isAccountingPage.value ? 'Muhasebe' : 'Kullanıcılar ve Erişimler');
const pageDescription = computed(() => isModuleSelectionPage.value ? 'Çalışma alanınızı seçin' : 'Ortak sistem yönetimi');
const isDark = ref(false);
const isCollapsed = ref(false);
const isMobileMenuOpen = ref(false);

const isActivePath = (href) => {
    const currentPath = page.url.split('?')[0].split('#')[0];
    if (href.startsWith('/muhasebe?section=')) {
        const selectedSection = new URLSearchParams(page.url.split('?')[1] || '').get('section') || 'overview';
        return currentPath === '/muhasebe' && selectedSection === href.split('=')[1];
    }
    if (href === '/muhasebe/fatura-listesi') return currentPath === href;
    if (href === '/teklif-takip') return currentPath === href || (currentPath.startsWith('/teklif-takip/') && !['/teklif-takip/yeni', '/teklif-takip/tanimlar'].includes(currentPath));
    if (href === '/tmgd-takip') return currentPath === href || (currentPath.startsWith(`${href}/`) && ![`${href}/gorsel-rapor`, `${href}/takvim`].includes(currentPath));
    if (['/atik-takip', '/teklif-takip/yeni'].includes(href)) return currentPath === href;
    return currentPath === href || currentPath.startsWith(`${href}/`);
};

const navItemClasses = (href) => [
    'group flex min-h-9 min-w-0 cursor-pointer items-center gap-3 overflow-hidden rounded-lg px-3 py-1.5 text-[13px] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600',
    isCollapsed && !isMobileMenuOpen ? 'lg:justify-center lg:px-0' : '',
    isActivePath(href)
        ? 'bg-brand-50 font-semibold text-brand-700 dark:bg-brand-500/10 dark:text-brand-400'
        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white',
];
const accountingNavItemClasses = (href) => [
    'group flex min-h-7 min-w-0 cursor-pointer items-center gap-2 overflow-hidden rounded-md px-2 py-1 text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600',
    isCollapsed && !isMobileMenuOpen ? 'lg:justify-center lg:px-0' : '',
    isActivePath(href)
        ? 'bg-brand-50 font-semibold text-brand-700 dark:bg-brand-500/10 dark:text-brand-400'
        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white',
];

onMounted(() => {
    isCollapsed.value = localStorage.getItem('sidebar-collapsed-v2') === 'true';
    isDark.value = localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', isDark.value);
});

const toggleSidebar = () => {
    isCollapsed.value = !isCollapsed.value;
    localStorage.setItem('sidebar-collapsed-v2', String(isCollapsed.value));
};

const toggleTheme = () => {
    isDark.value = !isDark.value;
    document.documentElement.classList.toggle('dark', isDark.value);
    localStorage.theme = isDark.value ? 'dark' : 'light';
};
</script>

<template>
    <div class="flex h-screen min-h-0 overflow-hidden bg-[#f8fafc] text-sm text-slate-600 transition-colors duration-300 dark:bg-[#0f172a] dark:text-slate-200">
        <div v-if="isMobileMenuOpen" aria-hidden="true" class="fixed inset-0 z-30 bg-slate-950/40 lg:hidden" @click="isMobileMenuOpen = false"></div>
        <aside :class="['fixed inset-y-0 left-0 z-40 flex h-full min-h-0 w-64 flex-col border-r border-slate-200 bg-white shadow-sm transition-[width,transform] duration-200 dark:border-slate-700 dark:bg-[#1e293b] lg:static lg:translate-x-0', isMobileMenuOpen ? 'translate-x-0' : '-translate-x-full', isCollapsed ? 'lg:w-14' : 'lg:w-52']">
            <div class="flex h-14 shrink-0 items-center justify-between border-b border-slate-100 px-3 dark:border-slate-700/50">
                <Link href="/moduller" class="flex min-w-0 items-center gap-3" aria-label="Modül seçimi" @click="isMobileMenuOpen = false">
                    <img src="/logo.png" alt="" class="h-8 w-8 shrink-0 object-contain">
                <span v-show="!isCollapsed || isMobileMenuOpen" class="truncate text-base font-bold tracking-tight text-slate-800 dark:text-white">Ulus Çevre</span>
                </Link>
                <button type="button" class="rounded-md p-2 text-slate-500 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700 lg:hidden" aria-label="Menüyü kapat" @click="isMobileMenuOpen = false">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
                <button type="button" class="hidden rounded-md p-2 text-slate-500 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700 lg:inline-flex" :aria-label="isCollapsed ? 'Menüyü genişlet' : 'Menüyü daralt'" @click="toggleSidebar">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="isCollapsed ? 'M9 5l7 7-7 7' : 'M15 5l-7 7 7 7'" /></svg>
                </button>
            </div>
            <nav class="custom-scrollbar flex-1 space-y-4 overflow-y-auto px-2 py-3" aria-label="Yönetim menüsü">
                <div v-if="isWastePage" class="space-y-1">
                    <p v-show="!isCollapsed || isMobileMenuOpen" class="flex min-h-9 items-center px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Atık Takip</p>
                    <Link v-if="!wasteStatisticsOnly" href="/atik-takip" title="Genel Bakış" :class="navItemClasses('/atik-takip')" :aria-current="isActivePath('/atik-takip') ? 'page' : undefined" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3v18h18M7 14l4-4 4 4 6-7" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Genel Bakış</span></Link>
                    <Link v-if="!wasteStatisticsOnly" href="/atik-takip/kayitlar" title="Tüm Taşıma Kayıtları" :class="navItemClasses('/atik-takip/kayitlar')" :aria-current="isActivePath('/atik-takip/kayitlar') ? 'page' : undefined" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7h18M5 7l1 13h12l1-13M9 7V4h6v3m-6 4v5m6-5v5" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Tüm Taşıma Kayıtları</span></Link>
                    <Link v-if="!wasteStatisticsOnly" href="/atik-takip/ureticiler" title="Atık Üreticisi Tesisler" :class="navItemClasses('/atik-takip/ureticiler')" :aria-current="isActivePath('/atik-takip/ureticiler') ? 'page' : undefined" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21V8l9-5 9 5v13M8 21v-8h8v8M7 9h.01M12 9h.01M17 9h.01" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Atık Üreticisi Tesisler</span></Link>
                    <Link v-if="!wasteStatisticsOnly" href="/atik-takip/isleme-tesisleri" title="Atık İşleme Tesisleri" :class="navItemClasses('/atik-takip/isleme-tesisleri')" :aria-current="isActivePath('/atik-takip/isleme-tesisleri') ? 'page' : undefined" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21V10h18v11M6 10V5h4v5m4 0V3h4v7M7 14h3m4 0h3m-10 4h3m4 0h3" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Atık İşleme Tesisleri</span></Link>
                    <Link v-if="user?.role === 'admin' || wasteStatisticsOnly" href="/atik-takip/istatistikler" title="Araç İstatistikleri" :class="navItemClasses('/atik-takip/istatistikler')" :aria-current="isActivePath('/atik-takip/istatistikler') ? 'page' : undefined" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 19V5m0 14h16M8 15v-4m4 4V7m4 8v-6" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Araç İstatistikleri</span></Link>
                    <a v-if="user?.role === 'admin'" href="/atik-takip/yedek" title="Tam veritabanı yedeğini indir" :class="navItemClasses('/atik-takip/yedek')"><svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v4h16v-4" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Tam veritabanı yedeğini indir</span></a>
                </div>
                <div v-if="isOfferPage" class="space-y-1">
                    <p v-show="!isCollapsed || isMobileMenuOpen" class="flex min-h-9 items-center px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Teklif Takip</p>
                    <Link href="/teklif-takip" title="Genel Bakış" :class="navItemClasses('/teklif-takip')" :aria-current="isActivePath('/teklif-takip') ? 'page' : undefined" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4h16v16H4zM8 8h8m-8 4h8m-8 4h5" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Genel Bakış</span></Link>
                    <Link href="/teklif-takip/yeni" title="Yeni Teklif" :class="navItemClasses('/teklif-takip/yeni')" :aria-current="page.url.startsWith('/teklif-takip/yeni') ? 'page' : undefined" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m-7-7h14" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Yeni Teklif</span></Link>
                    <Link href="/teklif-takip/tanimlar" title="Teklif etiketlerinin tanımları" :class="navItemClasses('/teklif-takip/tanimlar')" :aria-current="isActivePath('/teklif-takip/tanimlar') ? 'page' : undefined" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5.5A2.5 2.5 0 016.5 3H20v16H6.5A2.5 2.5 0 014 16.5v-11zM8 7h8M8 11h8M8 15h5" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Tanımlar</span></Link>
                </div>
                <div v-if="isTmgdPage" class="space-y-1">
                    <p v-show="!isCollapsed || isMobileMenuOpen" class="flex min-h-9 items-center px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">TMGD Takip</p>
                    <Link href="/tmgd-takip" title="Tesisler" :class="navItemClasses('/tmgd-takip')" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-7h6v7" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Tesisler</span></Link>
                    <Link href="/tmgd-takip/takvim" title="Ziyaret Takvimi" :class="navItemClasses('/tmgd-takip/takvim')" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 3v3m8-3v3M4 9h16M5 5h14a1 1 0 011 1v13H4V6a1 1 0 011-1zm3 8h3m-3 4h3m3-4h2" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Ziyaret Takvimi</span></Link>
                    <Link href="/tmgd-takip/gorsel-rapor" title="Görsel Rapor" :class="navItemClasses('/tmgd-takip/gorsel-rapor')" @click="isMobileMenuOpen = false"><svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 19V5m0 14h16M8 15v-4m4 4V7m4 8v-6" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Görsel Rapor</span></Link>
                </div>
                <div v-if="isAccountingPage" class="space-y-0.5">
                    <p v-show="!isCollapsed || isMobileMenuOpen" class="flex min-h-6 items-center px-2 text-[9px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Muhasebe</p>
                    <Link v-for="section in [{ key: 'overview', label: 'Genel Bakış' }, { key: 'companies', label: 'Cari Firmalar' }, { key: 'cdhs', label: 'ÇDHS' }, { key: 'ced_ptd', label: 'ÇED-PTD' }, { key: 'cys_csed_pir', label: 'ÇYPS-ÇSED-PİRHS' }, { key: 'kzcdhs', label: 'KZÇDHS' }, { key: 'waste_transport', label: 'ATIK TAŞIMA' }, { key: 'd_class_treatment', label: 'D SINIFI ATSHS' }, { key: 'tmgd', label: 'TMGD' }, { key: 'project', label: 'Proje' }]" :key="section.key" :href="`/muhasebe?section=${section.key}`" :title="section.label" :class="accountingNavItemClasses(`/muhasebe?section=${section.key}`)" @click="isMobileMenuOpen = false"><svg class="h-3.5 w-3.5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5h16v14H4zM8 9h8m-8 4h5M8 16h3" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">{{ section.label }}</span></Link>
                    <Link href="/muhasebe/fatura-listesi" title="Fatura Listesi" :class="accountingNavItemClasses('/muhasebe/fatura-listesi')" @click="isMobileMenuOpen = false"><svg class="h-3.5 w-3.5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 3h10a2 2 0 012 2v14l-2-1-3 1-2-1-3 1-2-1V5a2 2 0 012-2zm2 5h6m-6 4h6m-6 4h3" /></svg><span v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 truncate">Fatura Listesi</span></Link>
                </div>
                <div v-if="(isModuleSelectionPage || isManagementPage) && user?.role === 'admin'" class="space-y-1">
                    <p v-show="!isCollapsed || isMobileMenuOpen" class="flex min-h-9 items-center px-3 text-[10px] font-bold uppercase tracking-widest text-slate-400 dark:text-slate-500">Yönetim</p>
                    <Link href="/yonetim/kullanicilar" title="Kullanıcılar ve Erişimler" :class="['group flex min-h-9 items-center gap-3 rounded-lg px-3 py-1.5 text-[13px] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600', isCollapsed && !isMobileMenuOpen ? 'lg:justify-center lg:px-0' : '', page.url.startsWith('/yonetim/kullanicilar') ? 'bg-brand-50 font-semibold text-brand-700 dark:bg-brand-500/10 dark:text-brand-400' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white']" @click="isMobileMenuOpen = false">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.196-2.04M17 20H7m10 0v-2c0-.653-.125-1.277-.352-1.84M7 20H2v-2a3 3 0 015.196-2.04M7 20v-2c0-.653.125-1.277.352-1.84m0 0a5.002 5.002 0 019.296 0M15 7a3 3 0 11-6 0 3 3 0 011-6 0 3 3 0 010 6" /></svg>
                        <span v-show="!isCollapsed || isMobileMenuOpen" class="truncate">Kullanıcılar ve Erişimler</span>
                    </Link>
                    <Link href="/yonetim/kayit-sureleri" title="Kayıt Süreleri" :class="['group flex min-h-9 items-center gap-3 rounded-lg px-3 py-1.5 text-[13px] transition-colors', isCollapsed && !isMobileMenuOpen ? 'lg:justify-center lg:px-0' : '', page.url.startsWith('/yonetim/kayit-sureleri') ? 'bg-brand-50 font-semibold text-brand-700 dark:bg-brand-500/10 dark:text-brand-400' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800']" @click="isMobileMenuOpen = false">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        <span v-show="!isCollapsed || isMobileMenuOpen" class="truncate">Kayıt Süreleri</span>
                    </Link>
                </div>
            </nav>
            <div class="shrink-0 border-t border-slate-100 p-2 dark:border-slate-700/50">
                <div :class="['flex items-center gap-2 rounded-lg bg-slate-50 p-2 dark:bg-slate-800/60', isCollapsed && !isMobileMenuOpen ? 'lg:justify-center lg:px-0' : '']">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white" :title="user?.name || 'Kullanıcı'">
                        {{ user?.name ? user.name.charAt(0).toLocaleUpperCase('tr-TR') : 'K' }}
                    </div>
                    <div v-show="!isCollapsed || isMobileMenuOpen" class="min-w-0 flex-1">
                        <p class="truncate text-[10px] text-slate-500 dark:text-slate-400">Hoş geldiniz</p>
                        <p class="truncate text-xs font-semibold text-slate-800 dark:text-white">{{ user?.name || 'Kullanıcı' }}</p>
                        <p class="truncate text-[10px] text-slate-500 dark:text-slate-400">{{ accountRoleLabel }}</p>
                    </div>
                    <LogoutButton />
                </div>
            </div>
        </aside>

        <div class="flex h-full min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
        <header class="z-10 flex h-14 shrink-0 items-center justify-between border-b border-slate-200 bg-white/90 px-3 shadow-sm backdrop-blur-xl dark:border-slate-700 dark:bg-[#1e293b]/90 md:px-5">
            <div class="flex w-full items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <button type="button" aria-label="Menüyü aç" :aria-expanded="isMobileMenuOpen" class="rounded-md p-2 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700 lg:hidden" @click="isMobileMenuOpen = true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
                    </button>
                    <div class="truncate text-sm font-semibold text-slate-800 dark:text-white">{{ pageTitle }}</div>
                </div>

                <div class="flex items-center gap-2">
                    <Link href="/moduller" aria-label="Modül seçimine dön" class="inline-flex min-h-9 items-center gap-2 rounded-md border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-600 transition-colors hover:border-brand-300 hover:bg-brand-50 hover:text-brand-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300 dark:hover:border-brand-500 dark:hover:bg-brand-500/10 dark:hover:text-brand-300">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z" /></svg>
                        <span class="hidden sm:inline">Modüller</span>
                    </Link>
                    <button type="button" :aria-label="isDark ? 'Açık temaya geç' : 'Koyu temaya geç'" class="rounded-md p-2 text-slate-500 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700" @click="toggleTheme">
                        <svg v-if="!isDark" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
                        <svg v-else class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                    </button>
                </div>
            </div>
        </header>
        <main class="min-h-0 flex-1 overflow-y-auto"><div class="mx-auto w-full max-w-7xl p-4 sm:p-6"><slot /></div></main>
        </div>
    </div>
</template>
