<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PublicFooter from '@/components/PublicFooter.vue';
</script>

<template>
    <Head title="Advertising Policy — Impulse Media" />
    <div class="legal-page">
        <header class="legal-header">
            <Link href="/" class="logo-link">
                <img src="/images/logo.png" alt="Impulse Media" class="legal-logo" />
                <span class="logo-text">Impulse Media</span>
            </Link>
            <nav class="legal-nav">
                <Link href="/about" class="nav-text-link">About</Link>
                <Link href="/contact" class="nav-text-link">Contact</Link>
                <Link href="/login" class="nav-link">Log In</Link>
                <Link href="/register" class="nav-link nav-link-primary">Sign Up</Link>
            </nav>
        </header>

        <main class="legal-content">
            <h1><i class="fas fa-bullhorn"></i> Advertising &amp; Monetization Policy</h1>
            <p class="last-updated">Last updated: December 6, 2026</p>

            <section>
                <h2>1. Transparency &amp; Viewer-First Experience</h2>
                <p>
                    Advertising helps keep Impulse Media's FAST linear channels, creator discovery feeds, and ad-supported tiers accessible to viewers around the world while generating fair revenue for independent creators. Every display unit and video ad placement on <strong>impulsemedia.me</strong> is clearly labeled as <strong>"Advertisement"</strong> or <strong>"Ad"</strong> and separated from player controls and navigation elements.
                </p>
            </section>

            <section>
                <h2>2. Our 40/20 Linear Broadcast Ad Cadence</h2>
                <p>
                    Impulse Media's 24/7 linear television channels follow a structured <strong>40/20 broadcast clock</strong> every hour:
                </p>
                <ul>
                    <li><strong>40 Minutes of Curated Programming:</strong> Uninterrupted feature films, episodic series, and creator showcases.</li>
                    <li><strong>20 Minutes of Scheduled Ad Pods:</strong> Short, predictable commercial breaks distributed cleanly between programming blocks—never randomly interrupting dialogue mid-scene in ways that obscure playback controls.</li>
                </ul>
                <p>
                    Viewers who prefer an ad-free on-demand viewing experience can upgrade to an eligible ad-free membership plan or unlock individual Pay-Per-View releases.
                </p>
            </section>

            <section>
                <h2>3. Google AdSense &amp; Programmatic Video (IMA / VAST) Standards</h2>
                <p>
                    Impulse Media partners with <strong>Google AdSense</strong> and Google Interactive Media Ads (<strong>IMA3 / VAST / VMAP</strong>) as well as approved direct brand sponsors. All programmatic placements strictly comply with Google AdSense Program Policies:
                </p>
                <ul>
                    <li>Ads are never disguised as navigation menus, video playback buttons, or system alerts.</li>
                    <li>Display banners never overlap video player controls, subtitles, or interactive UI elements.</li>
                    <li>We never encourage accidental clicks, incentivize ad interactions, or place ads on empty/error pages.</li>
                    <li>Authorized digital sellers are transparently declared via our public <a href="/ads.txt">/ads.txt</a> file.</li>
                </ul>
            </section>

            <section>
                <h2>4. Advertiser Content Guidelines</h2>
                <p>
                    Whether delivered programmatically via Google AdSense or booked directly with our sales team, advertisements on Impulse Media must be lawful, truthful, and respectful of our community. We prohibit ads promoting:
                </p>
                <ul>
                    <li>Malware, phishing, deceptive downloads, or fraudulent financial schemes.</li>
                    <li>Illegal products, counterfeit goods, or unverified medical claims.</li>
                    <li>Hate speech, harassment, graphic violence, or sexually explicit content.</li>
                </ul>
            </section>

            <section>
                <h2>5. User Privacy, Consent Mode v2 &amp; Opt-Out Controls</h2>
                <p>
                    We respect your privacy choices. Impulse Media implements <strong>Google Consent Mode v2</strong>, defaulting advertising and analytics storage to denied until you choose your preferences in our cookie banner or via the <strong>Cookie Settings</strong> link in our footer.
                </p>
                <p>
                    You can also manage personalized advertising across Google partner sites at any time via <a href="https://adssettings.google.com" target="_blank" rel="noopener">Google Ad Settings</a>. For full details, please review our <Link href="/privacy-policy">Privacy Policy</Link>.
                </p>
            </section>

            <section>
                <h2>6. Partner With Impulse Media</h2>
                <p>
                    Interested in sponsoring a 24/7 linear channel or running direct video campaigns across our streaming network? Reach our partnerships team at <a href="mailto:advertising@impulsemedia.me">advertising@impulsemedia.me</a> or submit a message via our <Link href="/contact">Contact page</Link>.
                </p>
            </section>
        </main>

        <PublicFooter />
    </div>
</template>

<style scoped>
.legal-page {
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    background: linear-gradient(180deg, #0a0a14 0%, #111126 100%);
    color: rgba(255, 255, 255, 0.85);
    font-family: 'Poppins', 'Inter', -apple-system, sans-serif;
}

.legal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 18px 40px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
}

.logo-link {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
}

.legal-logo {
    height: 36px;
}

.logo-text {
    font-size: 1.1rem;
    font-weight: 700;
    color: #fff;
}

.legal-nav {
    display: flex;
    align-items: center;
    gap: 14px;
}

.nav-text-link {
    color: rgba(255, 255, 255, 0.72);
    text-decoration: none;
    font-size: 14px;
    font-weight: 500;
}

.nav-text-link:hover {
    color: #e84c72;
}

.nav-link {
    padding: 8px 18px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    color: rgba(255, 255, 255, 0.75);
    border: 1px solid rgba(255, 255, 255, 0.12);
}

.nav-link-primary {
    background: linear-gradient(135deg, #e84c72, #c23a5c);
    color: #fff;
    border: none;
}

.legal-content {
    flex: 1;
    max-width: 820px;
    width: 100%;
    margin: 0 auto;
    padding: 56px 24px;
}

.legal-content h1 {
    font-size: 32px;
    font-weight: 700;
    color: #fff;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.legal-content h1 i {
    color: #e84c72;
}

.last-updated {
    color: rgba(255, 255, 255, 0.45);
    font-size: 13px;
    margin-bottom: 36px;
}

.legal-content h2 {
    font-size: 20px;
    font-weight: 600;
    color: #fff;
    margin: 34px 0 12px;
    padding-bottom: 8px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
}

.legal-content p,
.legal-content li {
    font-size: 14.5px;
    line-height: 1.75;
    color: rgba(255, 255, 255, 0.68);
    margin-bottom: 10px;
}

.legal-content ul {
    padding-left: 20px;
    margin-bottom: 14px;
}

.legal-content a {
    color: #e84c72;
    text-decoration: none;
}

.legal-content a:hover {
    text-decoration: underline;
}

@media (max-width: 768px) {
    .legal-header {
        padding: 16px 20px;
    }
    .nav-text-link {
        display: none;
    }
    .legal-content h1 {
        font-size: 24px;
    }
}
</style>
