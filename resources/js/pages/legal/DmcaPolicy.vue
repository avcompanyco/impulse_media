<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PublicFooter from '@/components/PublicFooter.vue';
</script>

<template>
    <Head title="DMCA & Copyright Policy — Impulse Media" />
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
            <h1><i class="fas fa-copyright"></i> DMCA &amp; Copyright Policy</h1>
            <p class="last-updated">Last updated: December 6, 2026</p>

            <section>
                <h2>1. Respect for Intellectual Property</h2>
                <p>
                    Impulse Media respects the intellectual property rights of filmmakers, studios, musicians, and independent creators, and expects all users and content partners on <strong>impulsemedia.me</strong> to do the same. In accordance with the Digital Millennium Copyright Act of 1998 (<strong>17 U.S.C. § 512</strong>, the "DMCA"), we respond expeditiously to valid notices of alleged copyright infringement reported to our Designated Copyright Agent.
                </p>
            </section>

            <section>
                <h2>2. Submitting a DMCA Takedown Notice</h2>
                <p>
                    If you are a copyright owner, or an agent authorized to act on behalf of one, and believe that content hosted or streamed on Impulse Media infringes your copyright, please submit a written DMCA takedown notification containing all of the following statutory elements:
                </p>
                <ul>
                    <li><strong>Signature:</strong> A physical or electronic signature of a person authorized to act on behalf of the owner of an exclusive right that is allegedly infringed.</li>
                    <li><strong>Identification of the Copyrighted Work:</strong> A clear description of the copyrighted work claimed to have been infringed, or, if multiple works are covered by a single notice, a representative list of such works.</li>
                    <li><strong>Identification of the Infringing Material:</strong> Exact URLs (e.g., movie, series, episode, short, or creator channel link) and sufficient detail to enable Impulse Media to locate the material.</li>
                    <li><strong>Contact Information:</strong> Your full legal name, organization (if applicable), mailing address, telephone number, and a valid email address.</li>
                    <li><strong>Good-Faith Statement:</strong> A statement that you have a good-faith belief that use of the material in the manner complained of is not authorized by the copyright owner, its agent, or the law.</li>
                    <li><strong>Accuracy &amp; Authority Statement:</strong> A statement that the information in the notification is accurate, and under penalty of perjury, that you are authorized to act on behalf of the owner of an exclusive right that is allegedly infringed.</li>
                </ul>
            </section>

            <section>
                <h2>3. Designated Copyright Agent</h2>
                <p>Please send complete DMCA takedown notifications and counter-notifications to our Designated Agent:</p>
                <div class="agent-box">
                    <p><strong>Impulse Media — Legal &amp; DMCA Compliance</strong></p>
                    <p>Email: <a href="mailto:support@impulsemedia.me?subject=DMCA%20Takedown%20Notice">support@impulsemedia.me</a> (Subject line: <em>DMCA Takedown Notice</em>)</p>
                    <p>Web Portal: <Link href="/contact">impulsemedia.me/contact</Link></p>
                </div>
                <p>
                    Upon receipt of a compliant notice, Impulse Media will promptly remove or disable access to the identified material and notify the uploading creator.
                </p>
            </section>

            <section>
                <h2>4. Counter-Notification Procedure</h2>
                <p>
                    If your content was removed or disabled due to mistake or misidentification, you may submit a written counter-notification to our Designated Copyright Agent containing:
                </p>
                <ul>
                    <li>Your physical or electronic signature.</li>
                    <li>Identification of the material that was removed or disabled and the URL where it appeared prior to removal.</li>
                    <li>A statement under penalty of perjury that you have a good-faith belief that the material was removed or disabled as a result of mistake or misidentification.</li>
                    <li>Your name, address, telephone number, and email address, plus a statement consenting to the jurisdiction of the applicable federal district court and agreeing to accept service of process from the person who submitted the original DMCA notice.</li>
                </ul>
            </section>

            <section>
                <h2>5. Repeat Infringer Policy</h2>
                <p>
                    In accordance with the DMCA and other applicable laws, Impulse Media maintains a strict policy of terminating, in appropriate circumstances, the accounts of creators or users who are deemed repeat infringers. We also reserve the right to remove infringing content and suspend monetization privileges without prior notice.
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

.agent-box {
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 12px;
    padding: 18px 22px;
    margin: 14px 0;
}

.agent-box p {
    margin-bottom: 6px;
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
