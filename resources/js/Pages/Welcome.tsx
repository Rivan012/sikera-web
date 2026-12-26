import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useState, type KeyboardEvent } from 'react';
import { useTheme } from '@/contexts/theme-context';
import {
    BookOpenIcon,
    CheckIcon,
    ClockIcon,
    ExternalLinkIcon,
    MenuTwoIcon,
    MoonIcon,
    PhoneIcon,
    StarIcon,
    SunIcon,
    XIcon,
} from '@/icons';
import type { SharedProps } from '@/types/sikera';
import { cn } from '@/utils';

interface WelcomeTopic {
    code: string;
    title: string;
    has_video: boolean;
    video_count?: number;
    has_quiz: boolean;
    has_pdf: boolean;
}

interface WelcomeModule {
    id: number;
    number: string;
    title: string;
    subtitle: string;
    description: string;
    duration: string;
    topics: WelcomeTopic[];
}

interface WelcomeHotline {
    id: number;
    name: string;
    category: string;
    phone_display: string | null;
    tel_href: string | null;
    is_verified_phone: boolean;
    whatsapp_display: string | null;
    whatsapp_href: string | null;
    is_verified_whatsapp: boolean;
    address: string;
    operating_hours: string;
    description: string;
}

interface RatingSummary {
    total_ratings: number;
    average_rating: number | null;
}

interface BloodSwatch {
    label: string;
    status: string;
    tone: 'normal' | 'caution' | 'urgent';
    swatch_hex: string;
    note: string;
}

interface FigoRow {
    category: string;
    range: string;
    indicator: string;
}

interface WelcomeProps {
    modules: WelcomeModule[];
    totalTopicsCount: number;
    hotlines: WelcomeHotline[];
    ratingSummary: RatingSummary;
    bloodSpectrum: BloodSwatch[];
    figoVolumes: FigoRow[];
    dataLoadError: boolean;
}

const LEARNING_INSTRUMENTS = [
    {
        index: '01',
        title: 'Flipbook PDF dengan video dan kuis singkat',
        detail: 'Setiap subbab dibaca berurutan dalam format flipbook PDF, dilengkapi video pendamping YouTube dan kuis pemahaman singkat yang terintegrasi di titik baca materi.',
    },
    {
        index: '02',
        title: 'Kalender siklus haid dan skor nyeri WaLIDD',
        detail: 'Mahasiswi dapat mencatat riwayat menstruasi, memantau estimasi ovulasi dan masa subur, serta mengukur derajat nyeri dismenore memakai skala WaLIDD.',
    },
    {
        index: '03',
        title: 'Estimasi volume PBAC dan kalkulator IMT',
        detail: 'Menghitung skor pictorial blood loss (PBAC) untuk deteksi dini perdarahan berlebih sekaligus memantau Indeks Massa Tubuh beserta panduan gizi remaja.',
    },
    {
        index: '04',
        title: 'Refleksi harian dan retensi pengetahuan',
        detail: 'Latihan harian berisi kartu Trivia, pemeriksaan Mitos vs Fakta berbasis literatur medis, serta Catatan Mood pribadi untuk menjaga kebiasaan belajar.',
    },
];

const NAV_LINKS = [
    { href: '#silabus', label: 'Silabus Flipbook' },
    { href: '#instrumen', label: 'Instrumen Belajar' },
    { href: '#referensi-klinis', label: 'Referensi Klinis' },
    { href: '#rujukan', label: 'Direktori Layanan' },
];

export default function Welcome({
    modules,
    totalTopicsCount,
    hotlines,
    ratingSummary,
    bloodSpectrum,
    figoVolumes,
    dataLoadError,
}: WelcomeProps) {
    const { auth } = usePage<SharedProps>().props;
    const { theme, toggleTheme } = useTheme();
    const isDark = theme === 'dark';

    const [activeModuleIndex, setActiveModuleIndex] = useState(0);
    const [activeHotlineCategory, setActiveHotlineCategory] = useState('all');
    const [mobileNavOpen, setMobileNavOpen] = useState(false);

    useEffect(() => {
        if (!mobileNavOpen) {
            return;
        }
        const handleKeyDown = (event: globalThis.KeyboardEvent) => {
            if (event.key === 'Escape') {
                setMobileNavOpen(false);
            }
        };
        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [mobileNavOpen]);

    const activeModule = modules[activeModuleIndex] ?? modules[0] ?? null;

    const hotlineCategories = Array.from(new Set(hotlines.map((item) => item.category).filter(Boolean)));
    const visibleHotlines =
        activeHotlineCategory === 'all'
            ? hotlines
            : hotlines.filter((item) => item.category === activeHotlineCategory);

    const handleModuleTabKeyDown = (event: KeyboardEvent<HTMLButtonElement>, index: number) => {
        if (modules.length < 2) {
            return;
        }
        if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
            event.preventDefault();
            const next = (index + 1) % modules.length;
            setActiveModuleIndex(next);
            document.getElementById(`tab-modul-${modules[next].id}`)?.focus();
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
            event.preventDefault();
            const prev = (index - 1 + modules.length) % modules.length;
            setActiveModuleIndex(prev);
            document.getElementById(`tab-modul-${modules[prev].id}`)?.focus();
        }
    };

    const hasRealRating = ratingSummary.total_ratings > 0 && ratingSummary.average_rating !== null;

    return (
        <>
            <Head title="Beranda Edukasi Kesehatan Reproduksi" />
            <div className="min-h-svh bg-paper font-jakarta text-ink transition-colors duration-150 dark:bg-night dark:text-night-ink">
                <a
                    href="#konten-utama"
                    className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-pine-700 focus:px-4 focus:py-2.5 focus:text-sm focus:font-semibold focus:text-white"
                >
                    Lompat ke konten utama
                </a>

                <header className="sticky top-0 z-40 border-b border-rule bg-paper/95 backdrop-blur-xs dark:border-night-rule dark:bg-night/95">
                    <div className="mx-auto flex max-w-7xl items-center justify-between gap-2 px-3 py-2.5 sm:gap-3 sm:px-6 sm:py-3 lg:px-8">
                        <Link
                            href="/"
                            aria-label="Beranda SIKERA"
                            className="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-lg px-1 py-1 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 sm:gap-3 sm:px-1.5 dark:focus-visible:outline-pine-300"
                        >
                            <img
                                src="/images/sikera-logo.webp"
                                alt=""
                                width={36}
                                height={36}
                                fetchPriority="high"
                                className="size-8 shrink-0 sm:size-10"
                            />
                            <span className="flex flex-col">
                                <span className="font-editorial text-base leading-none font-bold tracking-tight whitespace-nowrap sm:text-lg">
                                    SIKERA
                                </span>
                                <span className="hidden text-xs text-ink-subtle sm:block dark:text-night-body">
                                    Sistem Informasi Kesehatan Reproduksi Remaja
                                </span>
                            </span>
                        </Link>

                        <nav aria-label="Navigasi halaman utama" className="hidden items-center gap-1 lg:flex">
                            {NAV_LINKS.map((item) => (
                                <a
                                    key={item.href}
                                    href={item.href}
                                    className="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-ink-body hover:bg-parchment hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:text-night-body dark:hover:bg-night-surface dark:hover:text-night-ink dark:focus-visible:outline-pine-300"
                                >
                                    {item.label}
                                </a>
                            ))}
                        </nav>

                        <div className="flex shrink-0 items-center gap-1.5 sm:gap-2">
                            <button
                                type="button"
                                onClick={toggleTheme}
                                aria-pressed={isDark}
                                aria-label={isDark ? 'Beralih ke mode terang' : 'Beralih ke mode gelap'}
                                className="inline-flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-lg border border-control-border bg-white px-2.5 py-2 text-xs font-semibold text-ink hover:bg-parchment focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 sm:px-3 dark:border-night-control dark:bg-night-surface dark:text-night-ink dark:hover:bg-night-raised dark:focus-visible:outline-pine-300"
                            >
                                {isDark ? <SunIcon className="size-4 text-ochre-300" /> : <MoonIcon className="size-4" />}
                                <span className="hidden sm:inline">{isDark ? 'Terang' : 'Gelap'}</span>
                            </button>

                            {auth.user ? (
                                <Link
                                    href="/dashboard"
                                    className="inline-flex min-h-11 items-center rounded-lg bg-pine-700 px-3 py-2 text-xs font-semibold text-white hover:bg-pine-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 sm:px-4 sm:py-2.5 sm:text-sm dark:bg-pine-400 dark:text-pine-950 dark:hover:bg-pine-300 dark:focus-visible:outline-pine-300"
                                >
                                    <span className="sm:hidden">Dasbor</span>
                                    <span className="hidden sm:inline">Buka Ruang Belajar</span>
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href="/login"
                                        className="hidden min-h-11 items-center rounded-lg border border-control-border bg-white px-3.5 py-2 text-sm font-semibold text-ink hover:bg-parchment focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 sm:inline-flex dark:border-night-control dark:bg-night-surface dark:text-night-ink dark:hover:bg-night-raised dark:focus-visible:outline-pine-300"
                                    >
                                        Masuk
                                    </Link>
                                    <Link
                                        href="/register"
                                        className="inline-flex min-h-11 items-center rounded-lg bg-pine-700 px-3 py-2 text-xs font-semibold text-white hover:bg-pine-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 sm:px-4 sm:py-2.5 sm:text-sm dark:bg-pine-400 dark:text-pine-950 dark:hover:bg-pine-300 dark:focus-visible:outline-pine-300"
                                    >
                                        <span className="sm:hidden">Daftar</span>
                                        <span className="hidden sm:inline">Daftar Responden</span>
                                    </Link>
                                </>
                            )}

                            <button
                                type="button"
                                onClick={() => setMobileNavOpen((open) => !open)}
                                aria-expanded={mobileNavOpen}
                                aria-controls="mobile-landing-nav"
                                aria-label={mobileNavOpen ? 'Tutup menu navigasi bagian' : 'Buka menu navigasi bagian'}
                                className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-control-border bg-white px-2.5 py-2 text-xs font-semibold text-ink hover:bg-parchment focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 lg:hidden dark:border-night-control dark:bg-night-surface dark:text-night-ink dark:hover:bg-night-raised dark:focus-visible:outline-pine-300"
                            >
                                {mobileNavOpen ? <XIcon className="size-4" /> : <MenuTwoIcon className="size-4" />}
                                <span>Menu</span>
                            </button>
                        </div>
                    </div>

                    {mobileNavOpen && (
                        <nav
                            id="mobile-landing-nav"
                            aria-label="Navigasi bagian halaman pada layar kecil"
                            className="border-t border-rule bg-paper px-4 py-3 lg:hidden dark:border-night-rule dark:bg-night"
                        >
                            <ul className="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                                {NAV_LINKS.map((item) => (
                                    <li key={item.href}>
                                        <a
                                            href={item.href}
                                            onClick={() => setMobileNavOpen(false)}
                                            className="flex min-h-11 items-center rounded-lg border border-rule bg-white px-3.5 py-2 text-sm font-semibold text-ink hover:bg-parchment focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:border-night-rule dark:bg-night-surface dark:text-night-ink dark:hover:bg-night-raised dark:focus-visible:outline-pine-300"
                                        >
                                            {item.label}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                            {!auth.user && (
                                <div className="mt-3 grid grid-cols-2 gap-2 border-t border-rule pt-3 sm:hidden dark:border-night-rule">
                                    <Link
                                        href="/login"
                                        onClick={() => setMobileNavOpen(false)}
                                        className="inline-flex min-h-11 items-center justify-center rounded-lg border border-control-border bg-white px-3 py-2 text-sm font-semibold text-ink hover:bg-parchment focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:border-night-control dark:bg-night-surface dark:text-night-ink dark:hover:bg-night-raised"
                                    >
                                        Masuk
                                    </Link>
                                    <Link
                                        href="/register"
                                        onClick={() => setMobileNavOpen(false)}
                                        className="inline-flex min-h-11 items-center justify-center rounded-lg bg-pine-700 px-3 py-2 text-sm font-semibold text-white hover:bg-pine-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:bg-pine-400 dark:text-pine-950 dark:hover:bg-pine-300"
                                    >
                                        Daftar Responden
                                    </Link>
                                </div>
                            )}
                        </nav>
                    )}
                </header>

                <main id="konten-utama">
                    {dataLoadError && (
                        <div className="mx-auto max-w-7xl px-4 pt-6 sm:px-6 lg:px-8">
                            <div
                                role="alert"
                                className="rounded-xl border border-clay-600 bg-clay-50 px-4 py-3 text-sm font-medium text-clay-800 dark:border-clay-300/50 dark:bg-clay-950 dark:text-clay-200"
                            >
                                Sebagian daftar modul dan rujukan belum dapat dimuat saat ini. Anda tetap dapat masuk atau mendaftar ke ruang belajar.
                            </div>
                        </div>
                    )}

                    <section className="mx-auto max-w-7xl px-4 py-8 sm:px-6 sm:py-14 lg:px-8 lg:py-16">
                        <div className="grid grid-cols-1 items-start gap-8 lg:grid-cols-12 lg:gap-10">
                            <div className="lg:col-span-7">
                                <div className="mb-4 flex items-center gap-3">
                                    <span className="inline-flex h-1.5 w-10 overflow-hidden rounded-sm" aria-hidden="true">
                                        <span className="w-7 bg-pine-700 dark:bg-pine-400" />
                                        <span className="w-3 bg-clay-600 dark:bg-clay-300" />
                                    </span>
                                    <span className="text-xs font-semibold text-pine-700 dark:text-pine-300">
                                        Publikasi Edukasi Kesehatan Kampus Universitas Bengkulu
                                    </span>
                                </div>

                                <h1 className="font-editorial text-3xl leading-tight font-bold tracking-tight sm:text-4xl lg:text-5xl">
                                    Literasi kesehatan reproduksi ilmiah, terukur, dan aman bagi mahasiswa baru.
                                </h1>

                                <p className="mt-4 max-w-2xl text-base leading-relaxed text-ink-body sm:text-lg dark:text-night-body">
                                    SIKERA mendampingi mahasiswa mempelajari anatomi reproduksi, pencatatan siklus menstruasi berbasis FIGO &amp; PBAC, batasan pergaulan sehat, perlindungan hukum UU TPKS, hingga evaluasi retensi pengetahuan dalam format flipbook PDF berurutan.
                                </p>

                                <div className="mt-7 flex flex-wrap items-center gap-3">
                                    {auth.user ? (
                                        <Link
                                            href="/modules"
                                            className="inline-flex min-h-12 items-center gap-2 rounded-lg bg-pine-700 px-5 py-3 text-sm font-semibold text-white hover:bg-pine-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:bg-pine-400 dark:text-pine-950 dark:hover:bg-pine-300"
                                        >
                                            <BookOpenIcon className="size-4" />
                                            Lanjutkan Modul Flipbook
                                        </Link>
                                    ) : (
                                        <>
                                            <Link
                                                href="/register"
                                                className="inline-flex min-h-12 items-center gap-2 rounded-lg bg-pine-700 px-5 py-3 text-sm font-semibold text-white hover:bg-pine-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:bg-pine-400 dark:text-pine-950 dark:hover:bg-pine-300"
                                            >
                                                Daftar Sebagai Responden Mahasiswa
                                            </Link>
                                            <a
                                                href="#silabus"
                                                className="inline-flex min-h-12 items-center rounded-lg border border-control-border bg-white px-5 py-3 text-sm font-semibold text-ink hover:bg-parchment focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:border-night-control dark:bg-night-surface dark:text-night-ink dark:hover:bg-night-raised"
                                            >
                                                Tinjau {modules.length} Modul Kurikulum
                                            </a>
                                        </>
                                    )}
                                </div>

                                <dl
                                    className={cn(
                                        'mt-8 grid gap-4 border-t border-rule pt-6 dark:border-night-rule',
                                        hasRealRating ? 'grid-cols-2 sm:grid-cols-4' : 'grid-cols-3',
                                    )}
                                >
                                    <div>
                                        <dt className="text-xs font-semibold text-ink-subtle dark:text-night-body">Modul Aktif</dt>
                                        <dd className="mt-1 font-editorial text-2xl font-bold sm:text-3xl">{modules.length}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs font-semibold text-ink-subtle dark:text-night-body">Subbab Materi</dt>
                                        <dd className="mt-1 font-editorial text-2xl font-bold sm:text-3xl">{totalTopicsCount}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs font-semibold text-ink-subtle dark:text-night-body">Jeda Post-Test</dt>
                                        <dd className="mt-1 font-editorial text-2xl font-bold sm:text-3xl">3 Hari</dd>
                                    </div>
                                    {hasRealRating && ratingSummary.average_rating !== null && (
                                        <div>
                                            <dt className="text-xs font-semibold text-ink-subtle dark:text-night-body">
                                                Rating ({ratingSummary.total_ratings} penilai)
                                            </dt>
                                            <dd className="mt-1 flex items-center gap-1.5 font-editorial text-2xl font-bold sm:text-3xl">
                                                <StarIcon filled className="size-5 text-ochre-800 dark:text-ochre-300" />
                                                <span>{ratingSummary.average_rating.toFixed(1)}/5</span>
                                            </dd>
                                        </div>
                                    )}
                                </dl>
                            </div>

                            <aside
                                aria-label="Protokol Evaluasi Pembelajaran N-Gain"
                                className="rounded-xl border border-rule bg-white p-5 shadow-sm sm:p-6 lg:col-span-5 dark:border-night-rule dark:bg-night-surface"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-rule pb-4 dark:border-night-rule">
                                    <span className="text-xs font-bold text-pine-700 dark:text-pine-300">
                                        Protokol Riset &amp; Alur Belajar
                                    </span>
                                    <span className="rounded-lg border border-ochre-800/25 bg-ochre-50 px-2.5 py-1 text-xs font-semibold text-ochre-800 dark:border-ochre-300/30 dark:bg-ochre-950 dark:text-ochre-300">
                                        Indeks N-Gain Hake
                                    </span>
                                </div>

                                <ol className="mt-5 flex flex-col gap-4">
                                    <li className="flex items-start gap-3">
                                        <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-pine-50 font-editorial text-sm font-bold text-pine-800 dark:bg-pine-dark-badge dark:text-pine-200">
                                            01
                                        </span>
                                        <div>
                                            <p className="text-sm font-bold">Pre-Test Awal Terpadu (1x)</p>
                                            <p className="mt-0.5 text-xs leading-relaxed text-ink-body dark:text-night-body">
                                                Responden mengerjakan Pre-Test umum satu kali sebelum Modul 1 dibuka untuk memetakan pemahaman dasar.
                                            </p>
                                        </div>
                                    </li>
                                    <li className="flex items-start gap-3">
                                        <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-pine-50 font-editorial text-sm font-bold text-pine-800 dark:bg-pine-dark-badge dark:text-pine-200">
                                            02
                                        </span>
                                        <div>
                                            <p className="text-sm font-bold">Modul Flipbook PDF Berurutan</p>
                                            <p className="mt-0.5 text-xs leading-relaxed text-ink-body dark:text-night-body">
                                                Setiap modul terbuka berurutan setelah seluruh subbab modul sebelumnya tuntas, disertai video pendamping dan kuis singkat.
                                            </p>
                                        </div>
                                    </li>
                                    <li className="flex items-start gap-3">
                                        <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-pine-50 font-editorial text-sm font-bold text-pine-800 dark:bg-pine-dark-badge dark:text-pine-200">
                                            03
                                        </span>
                                        <div>
                                            <p className="text-sm font-bold">Instrumen Self-Care &amp; Latihan Harian</p>
                                            <p className="mt-0.5 text-xs leading-relaxed text-ink-body dark:text-night-body">
                                                Selama proses belajar, mahasiswa memakai kalender haid WaLIDD/PBAC, kalkulator IMT, trivia, dan catatan mood.
                                            </p>
                                        </div>
                                    </li>
                                    <li className="flex items-start gap-3">
                                        <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-clay-50 font-editorial text-sm font-bold text-clay-800 dark:bg-clay-950 dark:text-clay-200">
                                            04
                                        </span>
                                        <div>
                                            <p className="text-sm font-bold">Post-Test Terpadu Setelah Jeda 3 Hari (1x)</p>
                                            <p className="mt-0.5 text-xs leading-relaxed text-ink-body dark:text-night-body">
                                                Post-Test akhir terbuka otomatis 72 jam setelah seluruh modul selesai untuk mengukur retensi pengetahuan nyata.
                                            </p>
                                        </div>
                                    </li>
                                </ol>

                                <div className="mt-5 rounded-lg border border-rule bg-parchment p-3.5 dark:border-night-rule dark:bg-night-raised">
                                    <p className="text-xs font-semibold text-ink-subtle dark:text-night-body">Rumus Efektivitas N-Gain:</p>
                                    <p className="mt-1 font-mono text-xs font-bold text-ink dark:text-night-ink">
                                        N-Gain = (Skor Post-Test - Skor Pre-Test) / (100 - Skor Pre-Test)
                                    </p>
                                </div>
                            </aside>
                        </div>
                    </section>

                    <section id="silabus" className="border-y border-rule bg-parchment py-10 sm:py-16 dark:border-night-rule dark:bg-night-surface/60">
                        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                            <div className="max-w-2xl">
                                <span className="text-xs font-bold text-pine-700 dark:text-pine-300">
                                    Kurikulum Terstruktur
                                </span>
                                <h2 className="mt-1 font-editorial text-2xl font-bold sm:text-3xl">
                                    Penjelajah Silabus &amp; Subbab Flipbook PDF
                                </h2>
                                <p className="mt-2 text-sm leading-relaxed text-ink-body dark:text-night-body">
                                    Pilih nomor modul untuk meninjau daftar subbab, durasi baca, serta ketersediaan materi PDF, video pendamping, dan kuis singkat.
                                </p>
                            </div>

                            {modules.length === 0 ? (
                                <p className="mt-6 rounded-xl border border-rule bg-white p-6 text-sm text-ink-body dark:border-night-rule dark:bg-night-surface dark:text-night-body">
                                    Daftar silabus sedang disiapkan oleh pengelola riset.
                                </p>
                            ) : (
                                <div className="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-12">
                                    <div
                                        role="tablist"
                                        aria-label="Daftar modul kurikulum"
                                        className="flex gap-2 overflow-x-auto pb-1 lg:col-span-5 lg:flex-col lg:overflow-visible"
                                    >
                                        {modules.map((mod, idx) => {
                                            const selected = idx === activeModuleIndex;
                                            return (
                                                <button
                                                    key={mod.id}
                                                    type="button"
                                                    role="tab"
                                                    id={`tab-modul-${mod.id}`}
                                                    aria-selected={selected}
                                                    aria-controls={`panel-modul-${mod.id}`}
                                                    onClick={() => setActiveModuleIndex(idx)}
                                                    onKeyDown={(event) => handleModuleTabKeyDown(event, idx)}
                                                    className={cn(
                                                        'flex min-h-12 min-w-56 shrink-0 items-start gap-3 rounded-lg border p-3.5 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 lg:min-w-0 dark:focus-visible:outline-pine-300',
                                                        selected
                                                            ? 'border-pine-700 bg-pine-700 text-white dark:border-pine-400 dark:bg-pine-400 dark:text-pine-950'
                                                            : 'border-rule bg-white text-ink hover:bg-paper dark:border-night-rule dark:bg-night-surface dark:text-night-ink dark:hover:bg-night-raised',
                                                    )}
                                                >
                                                    <span className="font-editorial text-lg font-bold">{mod.number}</span>
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block text-sm leading-snug font-bold">{mod.title}</span>
                                                        <span
                                                            className={cn(
                                                                'mt-1 block text-xs',
                                                                selected ? 'text-pine-100 dark:text-pine-950/80' : 'text-ink-subtle dark:text-night-body',
                                                            )}
                                                        >
                                                            {mod.topics.length} subbab &middot; {mod.duration}
                                                        </span>
                                                    </span>
                                                </button>
                                            );
                                        })}
                                    </div>

                                    {activeModule && (
                                        <div
                                            role="tabpanel"
                                            id={`panel-modul-${activeModule.id}`}
                                            aria-labelledby={`tab-modul-${activeModule.id}`}
                                            className="rounded-xl border border-rule bg-white p-5 shadow-sm sm:p-6 lg:col-span-7 dark:border-night-rule dark:bg-night-surface"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-rule pb-4 dark:border-night-rule">
                                                <div>
                                                    <span className="font-editorial text-sm font-bold text-pine-700 dark:text-pine-300">
                                                        Modul {activeModule.number}
                                                    </span>
                                                    <h3 className="mt-0.5 text-xl font-bold">{activeModule.title}</h3>
                                                </div>
                                                <span className="inline-flex items-center gap-1.5 rounded-lg border border-rule bg-parchment px-3 py-1 text-xs font-semibold text-ink-body dark:border-night-rule dark:bg-night-raised dark:text-night-body">
                                                    <ClockIcon className="size-3.5" />
                                                    {activeModule.duration}
                                                </span>
                                            </div>

                                            {activeModule.description && (
                                                <p className="mt-4 text-sm leading-relaxed text-ink-body dark:text-night-body">
                                                    {activeModule.description}
                                                </p>
                                            )}

                                            {activeModule.topics.length === 0 ? (
                                                <p className="mt-5 rounded-lg border border-rule bg-parchment p-4 text-sm text-ink-body dark:border-night-rule dark:bg-night-raised dark:text-night-body">
                                                    Subbab untuk modul ini belum dipublikasikan.
                                                </p>
                                            ) : (
                                                <ul className="mt-5 divide-y divide-rule dark:divide-night-rule">
                                                    {activeModule.topics.map((topic) => (
                                                        <li key={topic.code + topic.title} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                                            <div className="flex min-w-0 items-center gap-2.5">
                                                                <span className="shrink-0 rounded bg-pine-50 px-2 py-0.5 font-mono text-xs font-bold text-pine-800 dark:bg-pine-dark-badge dark:text-pine-200">
                                                                    {topic.code}
                                                                </span>
                                                                <span className="font-medium">{topic.title}</span>
                                                            </div>
                                                            <div className="flex shrink-0 flex-wrap items-center gap-1.5 text-xs font-semibold">
                                                                <span className="text-pine-700 dark:text-pine-300">
                                                                    {topic.has_pdf ? 'Flipbook PDF' : 'Ringkasan'}
                                                                </span>
                                                                {topic.has_video && (
                                                                    <span className="rounded border border-rule bg-parchment px-1.5 py-0.5 text-ink-body dark:border-night-rule dark:bg-night-raised dark:text-night-body">
                                                                        {topic.video_count && topic.video_count > 1
                                                                            ? `${topic.video_count} Video`
                                                                            : 'Video'}
                                                                    </span>
                                                                )}
                                                                {topic.has_quiz && (
                                                                    <span className="rounded border border-ochre-800/25 bg-ochre-50 px-1.5 py-0.5 text-ochre-800 dark:border-ochre-300/30 dark:bg-ochre-950 dark:text-ochre-300">
                                                                        Kuis
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}

                                            <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-rule pt-4 dark:border-night-rule">
                                                <span className="inline-flex items-center gap-1.5 text-xs font-medium text-ink-subtle dark:text-night-body">
                                                    <CheckIcon className="size-4 shrink-0 text-pine-700 dark:text-pine-300" />
                                                    {activeModuleIndex === 0
                                                        ? 'Terbuka segera setelah Pre-Test awal selesai dikerjakan'
                                                        : `Terbuka berurutan setelah Modul ${modules[activeModuleIndex - 1]?.number ?? ''} tuntas`}
                                                </span>
                                                <Link
                                                    href={auth.user ? `/modules/${activeModule.id}` : '/login'}
                                                    className="inline-flex min-h-11 items-center rounded-lg bg-pine-700 px-4 py-2 text-xs font-semibold text-white hover:bg-pine-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:bg-pine-400 dark:text-pine-950 dark:hover:bg-pine-300"
                                                >
                                                    {auth.user ? 'Buka Modul Ini' : 'Masuk untuk Membaca'}
                                                </Link>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    </section>

                    <section id="instrumen" className="mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-16 lg:px-8">
                        <div className="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:gap-12">
                            <div className="lg:col-span-4">
                                <div className="mb-3 flex items-center gap-3">
                                    <span className="inline-flex h-1.5 w-8 overflow-hidden rounded-sm" aria-hidden="true">
                                        <span className="w-5 bg-pine-700 dark:bg-pine-400" />
                                        <span className="w-3 bg-clay-600 dark:bg-clay-300" />
                                    </span>
                                    <span className="text-xs font-bold text-pine-700 dark:text-pine-300">
                                        Ruang Belajar Mandiri
                                    </span>
                                </div>
                                <h2 className="font-editorial text-2xl font-bold sm:text-3xl">
                                    Instrumen yang tersedia di dalam SIKERA
                                </h2>
                                <p className="mt-3 text-sm leading-relaxed text-ink-body dark:text-night-body">
                                    Selain membaca silabus, akun mahasiswa menyediakan alat pemantauan kesehatan reproduksi mandiri dan latihan harian untuk memperkuat pemahaman materi.
                                </p>
                            </div>

                            <ol className="grid grid-cols-1 gap-x-8 gap-y-6 border-t border-rule pt-6 sm:grid-cols-2 lg:col-span-8 lg:border-t-0 lg:pt-0 dark:border-night-rule">
                                {LEARNING_INSTRUMENTS.map((item) => (
                                    <li key={item.index} className="border-t border-rule pt-4 dark:border-night-rule">
                                        <span className="font-editorial text-lg font-bold text-clay-600 dark:text-clay-300">
                                            {item.index}
                                        </span>
                                        <h3 className="mt-1.5 text-base font-bold">{item.title}</h3>
                                        <p className="mt-1.5 text-sm leading-relaxed text-ink-body dark:text-night-body">
                                            {item.detail}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>

                    <section id="referensi-klinis" className="bg-pine-900 py-10 text-white sm:py-16 dark:bg-pine-950">
                        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                            <div className="grid grid-cols-1 gap-8 lg:grid-cols-12">
                                <div className="lg:col-span-6">
                                    <span className="text-xs font-bold text-ochre-300">
                                        Panduan Observasi Mandiri
                                    </span>
                                    <h2 className="mt-1 font-editorial text-2xl font-bold sm:text-3xl">
                                        Spektrum Warna Darah Menstruasi
                                    </h2>
                                    <p className="mt-2 text-sm leading-relaxed text-pine-100">
                                        Kenali variasi warna darah haid yang fisiologis dan tanda peringatan yang memerlukan pemeriksaan klinis.
                                    </p>

                                    <div className="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        {bloodSpectrum.map((item) => (
                                            <div key={item.label} className="rounded-xl border border-pine-800 bg-pine-950/70 p-4">
                                                <div className="flex items-center gap-2.5">
                                                    <span
                                                        className="size-4 shrink-0 rounded-sm border border-white/30"
                                                        style={{ backgroundColor: item.swatch_hex }}
                                                        aria-hidden="true"
                                                    />
                                                    <span className="text-sm font-bold text-white">{item.label}</span>
                                                </div>
                                                <p className="mt-1 text-xs font-semibold text-ochre-300">{item.status}</p>
                                                <p className="mt-1.5 text-xs leading-relaxed text-pine-100">{item.note}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div className="lg:col-span-6">
                                    <span className="text-xs font-bold text-ochre-300">
                                        Klasifikasi Klinis FIGO &amp; PBAC
                                    </span>
                                    <h2 className="mt-1 font-editorial text-2xl font-bold sm:text-3xl">
                                        Estimasi Volume Pengeluaran Siklus
                                    </h2>
                                    <p className="mt-2 text-sm leading-relaxed text-pine-100">
                                        Acuan kuantitatif untuk mendeteksi risiko perdarahan haid berlebih (Heavy Menstrual Bleeding) sejak dini.
                                    </p>

                                    <div className="mt-6 overflow-x-auto rounded-xl border border-pine-800 bg-pine-950/70">
                                        <table className="w-full min-w-full text-left text-sm">
                                            <thead className="border-b border-pine-800 text-xs font-semibold text-pine-200">
                                                <tr>
                                                    <th scope="col" className="px-4 py-3">Kategori</th>
                                                    <th scope="col" className="px-4 py-3">Volume / Siklus</th>
                                                    <th scope="col" className="px-4 py-3">Indikator Harian</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-pine-800/80 text-xs sm:text-sm">
                                                {figoVolumes.map((row) => (
                                                    <tr key={row.category} className="align-top">
                                                        <td className="px-4 py-3 font-bold text-white">{row.category}</td>
                                                        <td className="px-4 py-3 font-semibold whitespace-nowrap text-ochre-300">{row.range}</td>
                                                        <td className="px-4 py-3 leading-relaxed text-pine-100">{row.indicator}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section id="rujukan" className="border-t border-rule bg-parchment py-10 sm:py-16 dark:border-night-rule dark:bg-night-surface/60">
                        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                            <div className="flex flex-col justify-between gap-4 md:flex-row md:items-end">
                                <div className="max-w-2xl">
                                    <span className="text-xs font-bold text-clay-600 dark:text-clay-300">
                                        Jejaring Pendampingan Resmi
                                    </span>
                                    <h2 className="mt-1 font-editorial text-2xl font-bold sm:text-3xl">
                                        Direktori Layanan &amp; Rujukan Darurat Bengkulu
                                    </h2>
                                    <p className="mt-2 text-sm leading-relaxed text-ink-body dark:text-night-body">
                                        Layanan konseling kampus, satuan tugas PPKS, perlindungan perempuan, serta fasilitas kesehatan terdekat di Kota Bengkulu.
                                    </p>
                                </div>

                                {hotlineCategories.length > 1 && (
                                    <div
                                        role="tablist"
                                        aria-label="Filter kategori direktori layanan"
                                        className="flex gap-1.5 overflow-x-auto pb-1 md:pb-0"
                                    >
                                        <button
                                            type="button"
                                            role="tab"
                                            aria-selected={activeHotlineCategory === 'all'}
                                            onClick={() => setActiveHotlineCategory('all')}
                                            className={cn(
                                                'inline-flex min-h-11 shrink-0 items-center rounded-lg border px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:focus-visible:outline-pine-300',
                                                activeHotlineCategory === 'all'
                                                    ? 'border-pine-700 bg-pine-700 text-white dark:border-pine-400 dark:bg-pine-400 dark:text-pine-950'
                                                    : 'border-rule bg-white text-ink hover:bg-paper dark:border-night-rule dark:bg-night-surface dark:text-night-ink dark:hover:bg-night-raised',
                                            )}
                                        >
                                            Semua ({hotlines.length})
                                        </button>
                                        {hotlineCategories.map((category) => {
                                            const active = activeHotlineCategory === category;
                                            return (
                                                <button
                                                    key={category}
                                                    type="button"
                                                    role="tab"
                                                    aria-selected={active}
                                                    onClick={() => setActiveHotlineCategory(category)}
                                                    className={cn(
                                                        'inline-flex min-h-11 shrink-0 items-center rounded-lg border px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:focus-visible:outline-pine-300',
                                                        active
                                                            ? 'border-pine-700 bg-pine-700 text-white dark:border-pine-400 dark:bg-pine-400 dark:text-pine-950'
                                                            : 'border-rule bg-white text-ink hover:bg-paper dark:border-night-rule dark:bg-night-surface dark:text-night-ink dark:hover:bg-night-raised',
                                                    )}
                                                >
                                                    {category}
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>

                            {visibleHotlines.length === 0 ? (
                                <p className="mt-6 rounded-xl border border-rule bg-white p-5 text-sm text-ink-body dark:border-night-rule dark:bg-night-surface dark:text-night-body">
                                    Daftar kontak rujukan sedang diperbarui oleh pengelola layanan.
                                </p>
                            ) : (
                                <div className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                                    {visibleHotlines.map((item) => (
                                        <article
                                            key={item.id}
                                            className="flex flex-col justify-between gap-4 rounded-xl border border-rule bg-white p-5 dark:border-night-rule dark:bg-night-surface"
                                        >
                                            <div>
                                                <span className="text-xs font-bold text-pine-700 dark:text-pine-300">{item.category}</span>
                                                <h3 className="mt-1 text-base font-bold">{item.name}</h3>
                                                {item.description && (
                                                    <p className="mt-1.5 text-xs leading-relaxed text-ink-body dark:text-night-body">
                                                        {item.description}
                                                    </p>
                                                )}
                                                {item.address && (
                                                    <p className="mt-2.5 text-xs text-ink-subtle dark:text-night-body">
                                                        Lokasi: {item.address}
                                                    </p>
                                                )}
                                                {item.operating_hours && (
                                                    <p className="mt-1 text-xs text-ink-subtle dark:text-night-body">
                                                        Jam layanan: {item.operating_hours}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="flex flex-col gap-2">
                                                {item.is_verified_phone && item.tel_href && item.phone_display && (
                                                    <a
                                                        href={item.tel_href}
                                                        className="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-pine-700 bg-pine-50 px-4 py-2 text-xs font-bold text-pine-800 hover:bg-pine-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:border-pine-400 dark:bg-pine-dark-badge dark:text-pine-200 dark:hover:bg-pine-900"
                                                    >
                                                        <PhoneIcon className="size-4" />
                                                        Hubungi {item.phone_display}
                                                    </a>
                                                )}
                                                {item.is_verified_whatsapp && item.whatsapp_href && (
                                                    <a
                                                        href={item.whatsapp_href}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-control-border bg-white px-4 py-2 text-xs font-semibold text-ink hover:bg-parchment focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:border-night-control dark:bg-night-raised dark:text-night-ink dark:hover:bg-night-surface"
                                                    >
                                                        <ExternalLinkIcon className="size-3.5" />
                                                        Chat WhatsApp
                                                    </a>
                                                )}
                                                {!item.is_verified_phone && !item.is_verified_whatsapp && (
                                                    <span className="inline-flex min-h-11 items-center justify-center rounded-lg border border-rule bg-parchment px-3 py-2 text-xs font-medium text-ink-subtle dark:border-night-rule dark:bg-night-raised dark:text-night-body">
                                                        Kunjungi langsung sesuai alamat layanan
                                                    </span>
                                                )}
                                            </div>
                                        </article>
                                    ))}
                                </div>
                            )}
                        </div>
                    </section>
                </main>

                <footer className="border-t border-rule bg-paper py-8 dark:border-night-rule dark:bg-night">
                    <div className="mx-auto flex max-w-7xl flex-col items-start justify-between gap-4 px-4 text-xs text-ink-subtle sm:flex-row sm:items-center sm:px-6 lg:px-8 dark:text-night-body">
                        <div>
                            <p className="font-semibold text-ink dark:text-night-ink">
                                SIKERA &middot; Sistem Informasi Kesehatan Reproduksi Remaja Universitas Bengkulu
                            </p>
                            <p className="mt-1">
                                Edukasi ilmiah flipbook PDF, instrumen observasi mandiri, dan evaluasi N-Gain lintas kampus.
                            </p>
                        </div>
                        <nav aria-label="Tautan cepat footer" className="flex flex-wrap items-center gap-3">
                            {NAV_LINKS.map((item) => (
                                <a
                                    key={item.href}
                                    href={item.href}
                                    className="inline-flex min-h-11 items-center font-medium text-ink-body hover:text-pine-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine-700 dark:text-night-body dark:hover:text-pine-300 dark:focus-visible:outline-pine-300"
                                >
                                    {item.label}
                                </a>
                            ))}
                        </nav>
                    </div>
                </footer>
            </div>
        </>
    );
}
