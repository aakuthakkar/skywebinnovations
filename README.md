# Sky Web Innovations

Business website and marketing platform for **Sky Web Innovations** — a web design and development company.

Built with [Laravel](https://laravel.com), this project powers the public marketing site, a built-in admin dashboard, and a set of free SEO tools.

## What's inside

- **Public site** — services, projects, blog, and a CMS-backed page system
- **Admin dashboard** — manage pages, services, projects, blog posts, inquiries, and settings
- **SEO toolkit** (under `/admin/seo`)
  - Keyword & ranking tracker
  - Backlink monitor with an automated health checker (`/admin/seo/backlinks`)
  - Redirect manager
  - Technical SEO audits
- **Free public tools** (link magnets)
  - Website Cost Calculator — `/website-cost-calculator`
  - Backlink Checker — `/backlink-checker`

## Requirements

- PHP 8.2+
- Composer
- Node.js + npm
- MySQL (or any Laravel-supported database)

## Local setup

```bash
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Then visit `http://127.0.0.1:8000`.

> **Note:** `.env` holds your real credentials and is git-ignored — never commit it. For the optional Backlink Checker's external data, set `SERANKING_API_KEY` in `.env`.

## AI agent discovery

- `/llms.txt` and `/robots.txt` provide a public information index and declared content-use preferences.
- The home, contact, blog and published CMS pages support the explicit `Accept: text/markdown` header; normal browser requests continue to receive HTML.
- `/.well-known/ai-catalog.json` and `/mcp/server-card` advertise the public read-only Streamable HTTP endpoint at `/mcp`. The earlier server-card path is supported for scanner compatibility.
- MCP exposes only company details, services, published portfolio and links to request an estimate. It cannot submit a form, modify data or access admin information. Browser support for WebMCP is progressive.
- Content Signals allow search and real-time AI input but do not grant AI training permission. Review the policy if your preferences change.
- Hosting must serve Laravel's `public/` directory as the document root. Verify deployment HTTP headers (including `Vary: Accept`) and prevent the CDN from serving Markdown to regular HTML clients.

Run the targeted regression tests using `php artisan test --filter=AgentReadinessTest`.

## License

Proprietary — © Sky Web Innovations. All rights reserved.
