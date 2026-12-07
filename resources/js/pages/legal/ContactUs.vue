<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import PublicFooter from '@/components/PublicFooter.vue';

const page = usePage<any>();

const form = useForm({
    name: '',
    email: '',
    subject: '',
    message: '',
});

const flashMessage = computed(() => {
    if (page.props?.flash?.type === 'success' && page.props?.flash?.message) {
        return page.props.flash.message;
    }
    return '';
});

function submit() {
    form.post('/contact', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
        },
    });
}
</script>

<template>
    <Head title="Contact Us — Impulse Media" />
    <div class="editorial-page">
        <header class="editorial-header">
            <Link href="/" class="logo-link">
                <img src="/images/logo.png" alt="Impulse Media" class="editorial-logo" />
                <span class="logo-text">Impulse Media</span>
            </Link>
            <nav class="editorial-nav" aria-label="Primary navigation">
                <Link href="/about" class="nav-text-link">About</Link>
                <Link href="/pricing" class="nav-text-link">Pricing</Link>
                <Link href="/contact" class="nav-text-link active">Contact</Link>
                <Link href="/login" class="nav-link">Log In</Link>
                <Link href="/register" class="nav-link nav-link-primary">Sign Up</Link>
            </nav>
        </header>

        <main class="editorial-main">
            <section class="page-intro">
                <span class="eyebrow"><i class="fas fa-headset"></i> Get in Touch</span>
                <h1>Contact Impulse Media</h1>
                <p>
                    Have a question about your streaming membership, creator payouts, linear channel distribution, or advertising partnerships? Send our team a message below or reach the right department directly.
                </p>
            </section>

            <div class="contact-layout">
                <!-- Contact Form -->
                <section class="contact-form-card" aria-label="Contact form">
                    <h2>Send Us a Message</h2>

                    <div v-if="flashMessage" class="alert-success" role="status">
                        <i class="fas fa-check-circle"></i>
                        <span>{{ flashMessage }}</span>
                    </div>

                    <form @submit.prevent="submit" class="contact-form">
                        <div class="form-row">
                            <div class="field-group">
                                <label for="contact-name">Full Name *</label>
                                <input
                                    id="contact-name"
                                    v-model="form.name"
                                    type="text"
                                    placeholder="Your full name"
                                    required
                                />
                                <span v-if="form.errors.name" class="field-error">{{ form.errors.name }}</span>
                            </div>

                            <div class="field-group">
                                <label for="contact-email">Email Address *</label>
                                <input
                                    id="contact-email"
                                    v-model="form.email"
                                    type="email"
                                    placeholder="you@example.com"
                                    required
                                />
                                <span v-if="form.errors.email" class="field-error">{{ form.errors.email }}</span>
                            </div>
                        </div>

                        <div class="field-group">
                            <label for="contact-subject">Subject *</label>
                            <input
                                id="contact-subject"
                                v-model="form.subject"
                                type="text"
                                placeholder="e.g. Creator onboarding, Advertising inquiry, Billing support"
                                required
                            />
                            <span v-if="form.errors.subject" class="field-error">{{ form.errors.subject }}</span>
                        </div>

                        <div class="field-group">
                            <label for="contact-message">Message *</label>
                            <textarea
                                id="contact-message"
                                v-model="form.message"
                                rows="6"
                                placeholder="Tell us how our team can help..."
                                required
                            ></textarea>
                            <span v-if="form.errors.message" class="field-error">{{ form.errors.message }}</span>
                        </div>

                        <button type="submit" class="submit-btn" :disabled="form.processing">
                            <i class="fas" :class="form.processing ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i>
                            {{ form.processing ? 'Sending Message...' : 'Send Message' }}
                        </button>
                    </form>
                </section>

                <!-- Direct Departments -->
                <aside class="departments-column" aria-label="Department contacts">
                    <div class="dept-card">
                        <div class="dept-icon"><i class="fas fa-life-ring"></i></div>
                        <h3>Viewer &amp; Creator Support</h3>
                        <p>Account assistance, subscription billing, content uploads, and Creator Studio payout inquiries.</p>
                        <a href="mailto:support@impulsemedia.me" class="dept-link">support@impulsemedia.me</a>
                    </div>

                    <div class="dept-card">
                        <div class="dept-icon"><i class="fas fa-ad"></i></div>
                        <h3>Advertising &amp; Sponsorships</h3>
                        <p>Brand partnerships, linear channel sponsorships, VAST/VMAP video placements, and programmatic inquiries.</p>
                        <a href="mailto:advertising@impulsemedia.me" class="dept-link">advertising@impulsemedia.me</a>
                    </div>

                    <div class="dept-card">
                        <div class="dept-icon"><i class="fas fa-gavel"></i></div>
                        <h3>Legal, Privacy &amp; DMCA</h3>
                        <p>Copyright takedown notices, privacy requests, and compliance correspondence.</p>
                        <div class="dept-links-stack">
                            <Link href="/dmca" class="dept-link">View DMCA Takedown Procedure</Link>
                            <Link href="/privacy-policy" class="dept-link">View Privacy Policy</Link>
                        </div>
                    </div>
                </aside>
            </div>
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
}

.logo-link {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
}

.editorial-logo {
    height: 36px;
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
}

.nav-link-primary {
    background: linear-gradient(135deg, #e84c72, #c23a5c);
    color: #fff;
    border: none;
}

.editorial-main {
    flex: 1;
    max-width: 1080px;
    width: 100%;
    margin: 0 auto;
    padding: 52px 24px 72px;
}

.page-intro {
    max-width: 720px;
    margin-bottom: 40px;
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
    margin-bottom: 14px;
}

.page-intro h1 {
    font-size: 2.25rem;
    font-weight: 700;
    color: #fff;
    margin-bottom: 12px;
}

.page-intro p {
    font-size: 1rem;
    line-height: 1.7;
    color: rgba(255, 255, 255, 0.68);
}

.contact-layout {
    display: grid;
    grid-template-columns: 1.4fr 1fr;
    gap: 28px;
    align-items: start;
}

.contact-form-card {
    background: rgba(20, 22, 46, 0.65);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 18px;
    padding: 32px;
}

.contact-form-card h2 {
    font-size: 1.35rem;
    font-weight: 700;
    color: #fff;
    margin-bottom: 20px;
}

.alert-success {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 16px;
    border-radius: 12px;
    background: rgba(34, 197, 94, 0.14);
    border: 1px solid rgba(34, 197, 94, 0.35);
    color: #86efac;
    font-size: 0.92rem;
    margin-bottom: 20px;
}

.contact-form {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.field-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.field-group label {
    font-size: 0.85rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.85);
}

.field-group input,
.field-group textarea {
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 10px;
    padding: 12px 14px;
    color: #fff;
    font-size: 0.95rem;
    font-family: inherit;
    transition: border-color 0.2s;
}

.field-group input:focus,
.field-group textarea:focus {
    outline: none;
    border-color: #e84c72;
}

.field-error {
    color: #fca5a5;
    font-size: 0.8rem;
}

.submit-btn {
    align-self: flex-start;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 26px;
    border: none;
    border-radius: 10px;
    background: linear-gradient(135deg, #e84c72, #c23a5c);
    color: #fff;
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    transition: opacity 0.2s, transform 0.2s;
}

.submit-btn:hover:not(:disabled) {
    transform: translateY(-1px);
}

.submit-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.departments-column {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.dept-card {
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 16px;
    padding: 24px;
}

.dept-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: rgba(232, 76, 114, 0.14);
    color: #e84c72;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 12px;
}

.dept-card h3 {
    font-size: 1.05rem;
    font-weight: 600;
    color: #fff;
    margin-bottom: 8px;
}

.dept-card p {
    font-size: 0.88rem;
    line-height: 1.6;
    color: rgba(255, 255, 255, 0.62);
    margin-bottom: 12px;
}

.dept-link {
    color: #e84c72;
    font-size: 0.9rem;
    font-weight: 600;
    text-decoration: none;
}

.dept-link:hover {
    text-decoration: underline;
}

.dept-links-stack {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

@media (max-width: 860px) {
    .editorial-header {
        padding: 14px 20px;
    }
    .nav-text-link {
        display: none;
    }
    .contact-layout,
    .form-row {
        grid-template-columns: 1fr;
    }
    .contact-form-card {
        padding: 24px;
    }
}
</style>
