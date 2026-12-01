<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\Response;
use App\Core\Session;
use App\Services\CatalogService;
use App\Services\MarketDataService;
use App\Services\SettingsService;
use App\Services\SubscriptionService;

final class PublicController extends Controller
{
    public function __construct(
        \App\Core\Request $request,
        private readonly CatalogService $catalog,
        private readonly SubscriptionService $subscriptions,
        private readonly MarketDataService $market,
        private readonly SettingsService $settings
    ) {
        parent::__construct($request);
    }

    public function home(): Response
    {
        $plans = $this->subscriptions->plans();
        $market = $this->safeMarketPreview();
        $services = $this->catalog->services(true);

        return $this->view('public/home', [
            'pageTitle' => 'Your Digital World. One Powerful Platform.',
            'metaDescription' => 'Veltron Digital unifies digital services, wallet management, market intelligence, portfolios, savings and business tools in one secure platform.',
            'plans' => array_slice($plans, 0, 3),
            'featuredServices' => array_slice($services, 0, 6),
            'categories' => $this->catalog->categories(),
            'market' => $market,
            'stats' => $this->publicStats(),
            'catalogReady' => $services !== [],
            'announcement' => $this->settings->get('announcement', ''),
        ]);
    }

    public function about(): Response
    {
        return $this->view('public/about', [
            'pageTitle' => 'About Veltron Digital',
            'metaDescription' => 'Veltron Digital is a digital services marketplace and financial management platform built for individuals and businesses.',
            'stats' => $this->publicStats(),
        ]);
    }

    public function services(): Response
    {
        return $this->view('public/services', [
            'pageTitle' => 'Digital Services',
            'metaDescription' => 'Browse digital services available on Veltron Digital: verification, eSIM, virtual cards, domains, hosting, AI media and more.',
            'categories' => $this->catalog->categories(),
            'catalogReady' => $this->catalog->services(true) !== [],
        ]);
    }

    public function pricing(): Response
    {
        return $this->view('public/pricing', [
            'pageTitle' => 'Pricing',
            'metaDescription' => 'Transparent service pricing and Veltron subscription plans for individuals and businesses.',
            'plans' => $this->subscriptions->plans(),
            'categories' => $this->catalog->categories(),
        ]);
    }

    public function plans(): Response
    {
        return $this->view('public/plans', [
            'pageTitle' => 'Subscription Plans',
            'metaDescription' => 'Compare Veltron Digital subscription plans: Free, Pro, Business and Enterprise.',
            'plans' => $this->subscriptions->plans(),
            'currentPlan' => $this->user() !== null ? $this->subscriptions->current((int) $this->user()['id']) : null,
        ]);
    }

    public function faq(): Response
    {
        return $this->view('public/faq', [
            'pageTitle' => 'Frequently Asked Questions',
            'metaDescription' => 'Answers about wallets, orders, provider services, security and subscriptions on Veltron Digital.',
            'faqs' => $this->faqs(),
        ]);
    }

    public function help(): Response
    {
        return $this->view('public/help', [
            'pageTitle' => 'Help Centre',
            'metaDescription' => 'Guides for getting started, funding your wallet, placing orders and securing your Veltron account.',
            'faqs' => array_slice($this->faqs(), 0, 6),
        ]);
    }

    public function contact(): Response
    {
        return $this->view('public/contact', [
            'pageTitle' => 'Contact Veltron Digital',
            'metaDescription' => 'Contact the Veltron Digital team for account, order or partnership support.',
        ]);
    }

    public function contactSubmit(): Response
    {
        $limit = RateLimiter::hit('contact:' . $this->request->ip(), 5, 60);
        if (!$limit['allowed']) {
            Session::flash('danger', 'Too many messages sent. Please try again later.');
            return $this->redirect('/contact');
        }

        try {
            $data = $this->validate([
                'name' => 'required|min:2|max:120',
                'email' => 'required|email|max:190',
                'subject' => 'required|min:3|max:190',
                'message' => 'required|min:20|max:4000',
            ]);
        } catch (\App\Core\ValidationException $e) {
            return $this->failedValidation($e);
        }

        Database::insert('contact_messages', [
            'name' => $data['name'],
            'email' => $data['email'],
            'subject' => $data['subject'],
            'message' => $data['message'],
            'status' => 'new',
            'ip_address' => $this->request->ip(),
            'created_at' => now(),
        ]);
        Logger::info('contact', 'Contact message received', ['email' => $data['email']]);

        Session::flash('success', 'Thank you — your message has been received. Our team replies within one business day.');
        return $this->redirect('/contact');
    }

    public function terms(): Response
    {
        return $this->view('public/legal', [
            'pageTitle' => 'Terms of Service',
            'metaDescription' => 'Veltron Digital terms of service.',
            'heading' => 'Terms of Service',
            'updated' => '1 November 2026',
            'sections' => [
                ['Using Veltron Digital', 'Veltron Digital provides an interface to purchase digital services from third-party providers, together with self-service wallet, portfolio, savings and reporting tools. You must be at least 18 years old and provide accurate account information.'],
                ['Your wallet', 'Your Veltron wallet is an internal accounting record. Funds are not a bank deposit and are not insured. Wallet balances are only changed through verified transactions recorded in an immutable double-entry ledger.'],
                ['Provider services', 'Services fulfilled through the Tudowebs API are delivered by third-party providers. Availability depends on the platform API plan and the provider\'s own stock. Where a provider fails to deliver, the order is refunded to your wallet.'],
                ['Acceptable use', 'You may not use the platform for unlawful activity, to circumvent provider terms, or to interfere with platform security. Accounts involved in fraud or abuse may be suspended.'],
                ['Market information', 'Cryptocurrency prices are informational and provided by third parties. Veltron Digital does not custody crypto and does not provide investment advice.'],
                ['Subscriptions', 'Subscription plans grant platform feature entitlements. They are separate from any provider API plan. Fees are charged from your wallet and are non-refundable once a billing period has started.'],
                ['Liability', 'The platform is provided on an "as available" basis. To the extent permitted by law, Veltron Digital is not liable for indirect losses arising from provider outages or market movements.'],
                ['Changes', 'We may update these terms. Material changes will be announced on this page with a revised date.'],
            ],
        ]);
    }

    public function privacy(): Response
    {
        return $this->view('public/legal', [
            'pageTitle' => 'Privacy Policy',
            'metaDescription' => 'How Veltron Digital collects, uses and protects personal data.',
            'heading' => 'Privacy Policy',
            'updated' => '1 November 2026',
            'sections' => [
                ['What we collect', 'Account details (name, email, country), authentication metadata (sessions, device information), transaction records, support messages and optional profile information you provide.'],
                ['How we use it', 'To operate your account, process orders and wallet transactions, prevent fraud, provide support and meet legal obligations. We do not sell personal data.'],
                ['Third parties', 'Order details required to fulfil a service are shared with the relevant provider. Payment details are handled by the configured payment gateway; Veltron never stores card numbers.'],
                ['Security', 'Passwords are hashed, sensitive secrets are encrypted at rest, sessions are protected with HttpOnly cookies, and administrative actions are recorded in an audit log.'],
                ['Retention', 'Financial records are retained for the period required by applicable law. You may request account deletion, subject to record-keeping obligations.'],
                ['Your rights', 'You can access and update your profile, export transaction data, manage notification preferences and request a copy of your personal data by contacting support.'],
                ['Contact', 'Privacy questions can be sent through the contact page or to the platform support address.'],
            ],
        ]);
    }

    public function sitemap(): Response
    {
        $paths = ['/', '/about', '/services', '/pricing', '/plans', '/faq', '/help', '/contact', '/terms', '/privacy', '/login', '/register'];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($paths as $path) {
            $xml .= '  <url><loc>' . e(url($path)) . '</loc><changefreq>weekly</changefreq></url>' . "\n";
        }
        $xml .= '</urlset>';
        return Response::html($xml, 200)->withHeader('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $body = "User-agent: *\nAllow: /\nDisallow: /dashboard\nDisallow: /admin\nDisallow: /wallet\nDisallow: /orders\nDisallow: /settings\nDisallow: /webhooks\n\nSitemap: " . url('/sitemap.xml') . "\n";
        return Response::html($body, 200)->withHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function health(): Response
    {
        $healthy = true;
        try {
            Database::scalar('SELECT 1');
        } catch (\Throwable) {
            $healthy = false;
        }
        return Response::json([
            'status' => $healthy ? 'ok' : 'degraded',
            'service' => 'veltron-digital',
            'time' => date('c'),
            'database' => $healthy ? 'ok' : 'unavailable',
        ], $healthy ? 200 : 503);
    }

    private function safeMarketPreview(): array
    {
        try {
            return $this->market->markets(6);
        } catch (\Throwable $e) {
            Logger::warning('market', 'Homepage market preview failed', ['exception' => $e->getMessage()]);
            return ['ok' => false, 'data' => [], 'fetched_at' => null, 'stale' => false, 'message' => 'Market data is temporarily unavailable.'];
        }
    }

    private function publicStats(): array
    {
        try {
            return [
                'services' => (int) Database::scalar('SELECT COUNT(*) FROM services WHERE is_enabled = 1'),
                'orders' => (int) Database::scalar("SELECT COUNT(*) FROM orders WHERE status = 'completed'"),
                'customers' => (int) Database::scalar('SELECT COUNT(*) FROM users'),
            ];
        } catch (\Throwable) {
            return ['services' => 0, 'orders' => 0, 'customers' => 0];
        }
    }

    /** @return array<int,array{q:string,a:string}> */
    private function faqs(): array
    {
        return [
            ['q' => 'How does the Veltron wallet work?', 'a' => 'Your wallet is an internal ledger. You fund it through a configured payment gateway, then every order, refund, subscription and savings movement is recorded as a balanced double-entry transaction with a unique reference.'],
            ['q' => 'Which services can I buy?', 'a' => 'The marketplace is generated from the live provider catalogue. Only services included in the active API plan, switched on by the provider and permitted by the API key scopes are shown and purchasable.'],
            ['q' => 'What happens if a provider cannot fulfil an order?', 'a' => 'Funds are held in escrow before the provider is contacted. If the provider rejects or fails the order, the held amount is returned to your available balance automatically and the order is marked failed with the provider reason.'],
            ['q' => 'Why do prices sometimes change?', 'a' => 'Provider prices can change between browsing and ordering. If the price moved, the provider rejects the charge, nothing is taken, and your funds are returned so you can review the new price.'],
            ['q' => 'Does Veltron hold my cryptocurrency?', 'a' => 'No. The crypto market module is informational market data, and the portfolio module records holdings you enter manually. Veltron does not custody digital assets.'],
            ['q' => 'Is my wallet balance real money?', 'a' => 'It is a record of funds you have deposited through a configured payment provider. Deposits and withdrawals remain disabled until a gateway and the required compliance setup are configured.'],
            ['q' => 'How is my account secured?', 'a' => 'Passwords are hashed with PHP password_hash, sessions use HttpOnly and SameSite cookies, forms are CSRF protected, login is rate limited, and you can enable authenticator-app two-factor authentication with backup codes.'],
            ['q' => 'Can I upgrade or cancel my subscription?', 'a' => 'Yes. Plan changes take effect immediately and fees are charged from your wallet. You can cancel at any time and your account returns to the Free plan.'],
        ];
    }
}
