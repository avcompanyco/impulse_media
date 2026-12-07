<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PublicFooter from '@/components/PublicFooter.vue';

const props = withDefaults(
    defineProps<{
        stats?: {
            movies: number;
            series: number;
            shorts: number;
            creators: number;
            channels: number;
        };
    }>(),
    {
        stats: () => ({
            movies: 0,
            series: 0,
            shorts: 0,
            creators: 0,
            channels: 3,
        }),
    },
);
</script>

<template>
    <Head title="About Us — Impulse Media" />
    <div class="editorial-page">
        <header class="editorial-header">
            <Link href="/" class="logo-link">
                <img src="/images/logo.png" alt="Impulse Media" class="editorial-logo" />
                <span class="logo-text">Impulse Media</span>
            </Link>
            <nav class="editorial-nav" aria-label="Primary navigation">
                <Link href="/about" class="nav-text-link active">About</Link>
                <Link href="/pricing" class="nav-text-link">Pricing</Link>
                <Link href="/contact" class="nav-text-link">Contact</Link>
                <Link href="/login" class="nav-link">Log In</Link>
                <Link href="/register" class="nav-link nav-link-primary">Sign Up</Link>
            </nav>
        </header>

        <main class="editorial-main">
            <!-- Hero Section -->
            <section class="hero-section">
                <span class="eyebrow"><i class="fas fa-broadcast-tower"></i> Our Story &amp; Mission</span>
                <h1>Redefining Independent Cinema, 24/7 Linear TV, and Creator Streaming</h1>
                <p class="hero-lead">
                    Impulse Media is an independent digital entertainment network built at <strong>impulsemedia.me</strong> to bridge classic lean-back television with modern creator-owned streaming. From always-on FAST linear channels to on-demand feature films, episodic series, and vertical shorts, we put storytellers and audiences first.
                </p>
            </section>

            <!-- Live Platform Metrics -->
            <section class="stats-grid" aria-label="Platform overview">
                <div class="stat-card">
                    <div class="stat-value">{{ props.stats.channels }}</div>
                    <div class="stat-label">24/7 Linear Channels</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value">{{ props.stats.movies }}</div>
                    <div class="stat-label">Published Feature Films</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value">{{ props.stats.series }}</div>
                    <div class="stat-label">Original &amp; Indie Series</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value">{{ props.stats.creators }}</div>
                    <div class="stat-label">Independent Creators</div>
                </div>
            </section>

            <!-- Core Pillars -->
            <section class="pillars-section">
                <h2>How the Impulse Media Ecosystem Works</h2>
                <div class="pillars-grid">
                    <article class="pillar-card">
                        <div class="pillar-icon"><i class="fas fa-tv"></i></div>
                        <h3>24/7 FAST Linear Broadcasts</h3>
                        <p>
                            Our curated linear channels run around the clock with synchronized programming schedules and predictable 40/20 broadcast cadence—forty minutes of uninterrupted cinema and episodic blocks paired with concise, clearly labeled ad breaks. Viewers get the effortless discovery of live TV with the polish of modern streaming.
                        </p>
                    </article>

                    <article class="pillar-card">
                        <div class="pillar-icon"><i class="fas fa-film"></i></div>
                        <h3>On-Demand Catalog &amp; Pay-Per-View</h3>
                        <p>
                            Beyond live linear broadcasts, spectators can explore an expanding library of independent movies, multi-season series, and short-form stories. Creators decide whether titles are available through platform memberships, individual Pay-Per-View premieres, or ad-supported access.
                        </p>
                    </article>

                    <article class="pillar-card">
                        <div class="pillar-icon"><i class="fas fa-users"></i></div>
                        <h3>Fair Creator Economics</h3>
                        <p>
                            Independent filmmakers, podcasters, and digital studios retain full ownership of their work while earning transparent revenue splits across memberships and Pay-Per-View releases. Every view and watch-time segment is tracked cleanly in the Creator Studio with direct payout controls.
                        </p>
                    </article>

                    <article class="pillar-card">
                        <div class="pillar-icon"><i class="fas fa-shield-alt"></i></div>
                        <h3>Brand-Safe, Policy-First Streaming</h3>
                        <p>
                            Trust is foundational to both viewers and advertisers. Impulse Media enforces strict copyright compliance under the DMCA, adheres to Google AdSense Program Policies and Consent Mode v2 privacy standards, and reviews creator submissions before publication.
                        </p>
                    </article>
                </div>
            </section>

            <!-- Editorial Standards -->
            <section class="editorial-card">
                <h2>Our Editorial &amp; Programming Standards</h2>
                <p>
                    Every title distributed on Impulse Media undergoes metadata verification, format validation, and community-guideline review. We champion original voices across drama, comedy, documentary, action, sci-fi, and emerging short-form storytelling—giving independent producers an accessible global stage without sacrificing production standards or viewer trust.
                </p>
                <p>
                    Whether you are tuning in to discover your next favorite indie filmmaker, launching a channel for your studio catalog, or partnering with our advertising team to reach engaged streaming audiences, we welcome you to Impulse Media.
                </p>

                <div class="cta-row">
                    <Link href="/pricing" class="btn-primary-cta">
                        <i class="fas fa-play"></i> Explore Plans &amp; Membership
                    </Link>
                    <Link href="/contact" class="btn-secondary-cta">
                        <i class="fas fa-envelope"></i> Contact Our Team
                    </Link>
                </div>
            </section>
        </main>

        <PublicFooter />
    </div>
</template>

<style scoped>
.editorial-page {
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    background: linear-gradient(180deg, #0a0a14 0%, #111126 100%);
    color: rgba(255, 255, 255, 0.85);
    font-family: 'Poppins', 'Inter', -apple-system, sans-serif;
}

.editorial-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 18px 40px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
    background: rgba(10, 10, 20, 0.85);
    backdrop-filter: blur(12px);
    position: sticky;
    top: 0;
    z-index: 50;
}

.logo-link {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
}

.editorial-logo {
    height: 36px;
    width: auto;
}

.logo-text {
    font-size: 1.1rem;
    font-weight: 700;
    color: #fff;
}

.editorial-nav {
    display: flex;
    align-items: center;
    gap: 16px;
}

.nav-text-link {
    color: rgba(255, 255, 255, 0.72);
    text-decoration: none;
    font-size: 14px;
    font-weight: 500;
    transition: color 0.2s;
}

.nav-text-link:hover,
.nav-text-link.active {
    color: #e84c72;
}

.nav-link {
    padding: 8px 18px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    color: rgba(255, 255, 255, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.12);
    transition: all 0.2s;
}

.nav-link:hover {
    color: #fff;
    border-color: rgba(255, 255, 255, 0.25);
}

.nav-link-primary {
    background: linear-gradient(135deg, #e84c72, #c23a5c);
    color: #fff;
    border: none;
}

.nav-link-primary:hover {
    background: linear-gradient(135deg, #f05a80, #d44466);
}

.editorial-main {
    flex: 1;
    max-width: 1060px;
    width: 100%;
    margin: 0 auto;
    padding: 56px 24px 72px;
}

.hero-section {
    text-align: center;
    max-width: 820px;
    margin: 0 auto 48px;
}

.eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.1em;
    color: #e84c72;
    background: rgba(232, 76, 114, 0.12);
    border: 1px solid rgba(232, 76, 114, 0.25);
    padding: 6px 14px;
    border-radius: 999px;
    margin-bottom: 18px;
}

.hero-section h1 {
    font-size: 2.5rem;
    font-weight: 700;
    color: #fff;
    line-height: 1.2;
    margin-bottom: 18px;
}

.hero-lead {
    font-size: 1.05rem;
    line-height: 1.75;
    color: rgba(255, 255, 255, 0.72);
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 56px;
}

.stat-card {
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 14px;
    padding: 24px 18px;
    text-align: center;
}

.stat-value {
    font-size: 2rem;
    font-weight: 700;
    color: #fff;
    margin-bottom: 6px;
}

.stat-label {
    font-size: 0.85rem;
    color: rgba(255, 255, 255, 0.58);
}

.pillars-section h2,
.editorial-card h2 {
    font-size: 1.6rem;
    font-weight: 700;
    color: #fff;
    margin-bottom: 24px;
}

.pillars-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
    margin-bottom: 48px;
}

.pillar-card {
    background: rgba(20, 22, 46, 0.6);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 16px;
    padding: 28px;
}

.pillar-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(232, 76, 114, 0.14);
    color: #e84c72;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    margin-bottom: 16px;
}

.pillar-card h3 {
    font-size: 1.15rem;
    font-weight: 600;
    color: #fff;
    margin-bottom: 10px;
}

.pillar-card p,
.editorial-card p {
    font-size: 0.94rem;
    line-height: 1.75;
    color: rgba(255, 255, 255, 0.68);
    margin-bottom: 14px;
}

.editorial-card {
    background: linear-gradient(145deg, rgba(255, 255, 255, 0.04), rgba(255, 255, 255, 0.015));
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 18px;
    padding: 36px;
}

.cta-row {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    margin-top: 24px;
}

.btn-primary-cta,
.btn-secondary-cta {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 24px;
    border-radius: 10px;
    font-size: 0.95rem;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-primary-cta {
    background: linear-gradient(135deg, #e84c72, #c23a5c);
    color: #fff;
}

.btn-primary-cta:hover {
    transform: translateY(-1px);
    color: #fff;
}

.btn-secondary-cta {
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.14);
    color: #fff;
}

.btn-secondary-cta:hover {
    background: rgba(255, 255, 255, 0.12);
    color: #fff;
}

@media (max-width: 820px) {
    .editorial-header {
        padding: 14px 20px;
    }
    .nav-text-link {
        display: none;
    }
    .hero-section h1 {
        font-size: 1.85rem;
    }
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    .pillars-grid {
        grid-template-columns: 1fr;
    }
    .editorial-card {
        padding: 24px;
    }
}
</style>
