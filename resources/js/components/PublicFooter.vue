<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

function openCookieSettings() {
    if (typeof window === 'undefined') {
        return;
    }
    try {
        localStorage.removeItem('cookie_consent');
    } catch {
        // Ignore storage restrictions
    }
    window.dispatchEvent(new CustomEvent('open-cookie-settings'));
    window.location.reload();
}
</script>

<template>
    <footer class="public-footer" role="contentinfo">
        <div class="footer-container">
            <div class="footer-grid">
                <!-- Brand Overview -->
                <div class="footer-brand">
                    <Link href="/" class="brand-link">
                        <img src="/images/logo.png" alt="Impulse Media" class="footer-logo" />
                        <span class="brand-name">Impulse Media</span>
                    </Link>
                    <p class="brand-description">
                        A next-generation FAST linear TV and on-demand streaming ecosystem uniting 24/7 curated channels, independent cinema, original series, and short-form video creators worldwide.
                    </p>
                    <div class="brand-contact">
                        <a href="mailto:support@impulsemedia.me" class="contact-pill">
                            <i class="fas fa-envelope"></i>
                            support@impulsemedia.me
                        </a>
                        <a href="mailto:advertising@impulsemedia.me" class="contact-pill">
                            <i class="fas fa-bullhorn"></i>
                            advertising@impulsemedia.me
                        </a>
                    </div>
                </div>

                <!-- Quick Links -->
                <div class="footer-column">
                    <h3 class="column-title">Explore</h3>
                    <ul class="column-links">
                        <li><Link href="/">Live TV &amp; Channels</Link></li>
                        <li><Link href="/dashboard">On-Demand Catalog</Link></li>
                        <li><Link href="/shorts">Impulse Shorts</Link></li>
                        <li><Link href="/pricing">Plans &amp; Pricing</Link></li>
                        <li><Link href="/register">Become a Creator</Link></li>
                    </ul>
                </div>

                <!-- Trust & Compliance -->
                <div class="footer-column">
                    <h3 class="column-title">Company &amp; Trust</h3>
                    <ul class="column-links">
                        <li><Link href="/about">About Us</Link></li>
                        <li><Link href="/contact">Contact Us</Link></li>
                        <li><Link href="/advertising-policy">Advertising Policy</Link></li>
                        <li><Link href="/dmca">DMCA Policy</Link></li>
                    </ul>
                </div>

                <!-- Legal & Privacy -->
                <div class="footer-column">
                    <h3 class="column-title">Legal &amp; Privacy</h3>
                    <ul class="column-links">
                        <li><Link href="/privacy-policy">Privacy Policy</Link></li>
                        <li><Link href="/terms-of-service">Terms of Service</Link></li>
                        <li>
                            <button type="button" class="cookie-trigger" @click="openCookieSettings">
                                <i class="fas fa-cookie-bite"></i> Cookie Settings
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="footer-bottom">
                <p class="copyright">
                    &copy; {{ new Date().getFullYear() }} Impulse Media. All rights reserved. Streaming at impulsemedia.me.
                </p>
                <div class="compliance-badges">
                    <span class="compliance-badge"><i class="fas fa-shield-alt"></i> Consent Mode v2</span>
                    <span class="compliance-badge"><i class="fas fa-check-circle"></i> DMCA Compliant</span>
                </div>
            </div>
        </div>
    </footer>
</template>

<style scoped>
.public-footer {
    background: linear-gradient(180deg, #090914 0%, #05050b 100%);
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    color: rgba(255, 255, 255, 0.72);
    padding: 3.5rem 1.5rem 2rem;
    font-family: 'Poppins', 'Inter', -apple-system, sans-serif;
}

.footer-container {
    max-width: 1200px;
    margin: 0 auto;
}

.footer-grid {
    display: grid;
    grid-template-columns: 1.8fr 1fr 1fr 1fr;
    gap: 2.5rem;
    padding-bottom: 2.5rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
}

.brand-link {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    text-decoration: none;
    margin-bottom: 1rem;
}

.footer-logo {
    height: 36px;
    width: auto;
    object-fit: contain;
}

.brand-name {
    font-size: 1.15rem;
    font-weight: 700;
    color: #fff;
    letter-spacing: -0.02em;
}

.brand-description {
    font-size: 0.875rem;
    line-height: 1.65;
    color: rgba(255, 255, 255, 0.58);
    margin: 0 0 1.25rem;
    max-width: 380px;
}

.brand-contact {
    display: flex;
    flex-wrap: wrap;
    gap: 0.6rem;
}

.contact-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.4rem 0.75rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.08);
    color: rgba(255, 255, 255, 0.78);
    font-size: 0.75rem;
    text-decoration: none;
    transition: all 0.2s ease;
}

.contact-pill:hover {
    border-color: rgba(232, 76, 114, 0.5);
    color: #fff;
    background: rgba(232, 76, 114, 0.08);
}

.contact-pill i {
    color: #e84c72;
}

.column-title {
    font-size: 0.8rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #fff;
    margin: 0 0 1rem;
}

.column-links {
    list-style: none;
    padding: 0;
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.column-links a,
.cookie-trigger {
    font-size: 0.875rem;
    color: rgba(255, 255, 255, 0.6);
    text-decoration: none;
    transition: color 0.2s ease;
    background: none;
    border: none;
    padding: 0;
    cursor: pointer;
    font-family: inherit;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    text-align: left;
}

.column-links a:hover,
.cookie-trigger:hover {
    color: #e84c72;
}

.footer-bottom {
    padding-top: 1.5rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 1rem;
}

.copyright {
    font-size: 0.8rem;
    color: rgba(255, 255, 255, 0.45);
    margin: 0;
}

.compliance-badges {
    display: flex;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.compliance-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.75rem;
    color: rgba(255, 255, 255, 0.6);
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.07);
    padding: 0.3rem 0.7rem;
    border-radius: 999px;
}

.compliance-badge i {
    color: #22c55e;
}

@media (max-width: 900px) {
    .footer-grid {
        grid-template-columns: 1fr 1fr;
    }
}

@media (max-width: 560px) {
    .public-footer {
        padding: 2.5rem 1.25rem 1.75rem;
    }
    .footer-grid {
        grid-template-columns: 1fr;
        gap: 1.75rem;
    }
    .footer-bottom {
        flex-direction: column;
        align-items: flex-start;
    }
}
</style>
