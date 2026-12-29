# High-Performance PHP & Laravel Production Playbook

A reusable, field-tested guide for turning a slow PHP / Laravel web application (3–5 s page loads) into a sub-100 ms, near-instant production app on low-cost cloud hosting (Render, Railway, Fly.io, VPS) + managed PostgreSQL (Supabase, Neon, RDS).

---

## Real Before & After Results (Measured Live on Render Free + Supabase)

| Metric | Before | After | Improvement |
| :--- | :---: | :---: | :---: |
| `GET /` TTFB (keep-alive) | **1,482 ms** | **81 ms** | **18.3× faster** |
| Server PHP processing time | ~1,400 ms | **~6–10 ms** | **>100× faster** |
| Static CSS (`erp.css`) | 596 ms, 21 KB, uncached | **75 ms, 4.2 KB, 1-yr `immutable`** | **8× faster / 0 ms repeat** |
| Page-to-page navigation | 2.5–3.5 s (full reload + 4–8 API calls) | **< 15 ms (prefetched) / ~85 ms (uncached)** | **Near-instant** |
| Render ↔ Supabase DB RTT | ~75 ms (Singapore ↔ Tokyo) | **~2 ms (Singapore ↔ Singapore)** | **37× lower DB ping** |

---

## Step 1: Always Measure First (Find the Real Bottleneck)

Never guess why a live site is slow. Run a single keep-alive `curl` probe against:
1. A zero-DB, zero-session route (`/up`),
2. A normal HTML route (`/`), and
3. A static asset (`/app.css`).

```bash
curl -sS --compressed \
  -o /dev/null -w "UP   code=%{http_code} ttfb=%{time_starttransfer}s size=%{size_download}\n" https://your-app.com/up \
  -o /dev/null -w "HOME code=%{http_code} ttfb=%{time_starttransfer}s size=%{size_download}\n" https://your-app.com/ \
  -o /dev/null -w "CSS  code=%{http_code} ttfb=%{time_starttransfer}s size=%{size_download}\n" https://your-app.com/app.css

curl -sI --compressed https://your-app.com/
```

### How to Read the Output
- **CSS is fast (~70 ms), `/up` is slow (~300 ms):** PHP is booting the framework from scratch on every request → switch to **FrankenPHP + Laravel Octane** (Step 2).
- **`/up` is fast, `/` is 1,000+ ms slower:** Session or auth middleware is hitting a remote database on every request → switch to **Cookie/Redis sessions + cached user provider** (Step 3).
- **CSS has no `Cache-Control` or no `Content-Encoding`:** Static assets are being re-downloaded uncompressed on every page → serve via **Caddy/Nginx with Zstd/Brotli/Gzip + `immutable`** (Step 2 & 7).
- **HTML is fast, but tables take 2–3 s to appear:** Client JS is firing waterfall `/api/*` requests after HTML load → **SSR-preload cached data + lazy-load hidden tabs + PJAX** (Step 6).

---

## Step 2: Run Persistent Workers (FrankenPHP + Laravel Octane)

Standard `php -S` and classic PHP-FPM destroy and rebuild the entire Laravel application (30+ service providers, config, router, container) on **every single request**. On low-CPU containers (`0.1–0.5 vCPU`), that alone costs 150–300 ms per request.

**Solution:** Use **FrankenPHP** in **worker mode** with **Laravel Octane**. Laravel boots once and stays resident in RAM (~5–15 ms per request).

### 1. Install Octane
```bash
composer require laravel/octane
php artisan vendor:publish --tag=octane-config
```
In `config/octane.php`:
```php
'server' => env('OCTANE_SERVER', 'frankenphp'),
```

### 2. Add `public/frankenphp-worker.php`
```php
<?php

$_SERVER['APP_BASE_PATH'] = $_ENV['APP_BASE_PATH'] ?? $_SERVER['APP_BASE_PATH'] ?? __DIR__.'/..';
$_SERVER['APP_PUBLIC_PATH'] = $_ENV['APP_PUBLIC_PATH'] ?? $_SERVER['APP_PUBLIC_PATH'] ?? __DIR__;

require __DIR__.'/../vendor/laravel/octane/bin/frankenphp-worker.php';
```

### 3. Production `docker/Caddyfile`
```caddyfile
{
	auto_https off
	admin off

	frankenphp {
		worker {
			file /var/www/html/public/frankenphp-worker.php
			num {$OCTANE_WORKERS:2}
		}
	}
}

:{$PORT:8000} {
	root * /var/www/html/public
	encode zstd br gzip

	@static_assets path /erp/* /build/*
	header @static_assets Cache-Control "public, max-age=31536000, immutable"

	php_server {
		index frankenphp-worker.php
		try_files {path} frankenphp-worker.php
		resolve_root_symlink
	}
}
```

### 4. Production `Dockerfile` (with OPcache JIT + Render Capability Fix)
```dockerfile
FROM dunglas/frankenphp:1-php8.4-alpine AS app

RUN install-php-extensions \
    pdo_pgsql \
    mbstring \
    bcmath \
    opcache \
    pcntl \
    redis

RUN { \
    echo 'expose_php=Off'; \
    echo 'opcache.enable=1'; \
    echo 'opcache.enable_cli=1'; \
    echo 'opcache.memory_consumption=128'; \
    echo 'opcache.interned_strings_buffer=16'; \
    echo 'opcache.max_accelerated_files=20000'; \
    echo 'opcache.validate_timestamps=0'; \
    echo 'opcache.jit=1255'; \
    echo 'opcache.jit_buffer_size=64M'; \
    } > /usr/local/etc/php/conf.d/opcache.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --optimize-autoloader

COPY . .

# IMPORTANT for Render / sandboxed containers:
# Strip Linux CAP_NET_BIND_SERVICE file capabilities from frankenphp to avoid "Operation not permitted"
RUN rm -f .env \
    && cp /usr/local/bin/frankenphp /tmp/frankenphp \
    && mv /tmp/frankenphp /usr/local/bin/frankenphp \
    && chmod 755 /usr/local/bin/frankenphp \
    && composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && chmod +x docker/start.sh

ENV APP_ENV=production APP_DEBUG=false OCTANE_SERVER=frankenphp OCTANE_WORKERS=2 MAX_REQUESTS=500
CMD ["./docker/start.sh"]
```

### 5. Boot Script (`docker/start.sh`)
Always cache config, routes, and views once on container boot:
```sh
#!/bin/sh
set -e

php artisan config:cache --ansi
php artisan route:cache --ansi
php artisan view:cache --ansi
php artisan migrate --force --ansi

export LARAVEL_OCTANE=1
export APP_BASE_PATH=/var/www/html
export APP_PUBLIC_PATH=/var/www/html/public
export MAX_REQUESTS="${OCTANE_MAX_REQUESTS:-500}"
exec frankenphp run --config /var/www/html/docker/Caddyfile
```

> **Octane Safety Rule:** Never store request-specific data in mutable `static` class properties or singleton properties — keep controllers and services stateless. Set `MAX_REQUESTS=500` so workers recycle cleanly and never leak RAM.

---

## Step 3: Eliminate Hidden Per-Request Database Queries

Even on pages with "zero queries," default Laravel settings often run **3 remote DB queries per request**:
1. `SELECT * FROM sessions` (session read)
2. `SELECT * FROM users` (`Auth::user()`)
3. `UPDATE sessions` (session write)

### 1. Never Use `SESSION_DRIVER=database` Over a Remote DB
Use encrypted stateless cookies (or local/same-region Redis):
```env
SESSION_DRIVER=cookie
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
```
- **0 DB queries** for sessions.
- Works across multiple workers and deploys.
- Proof it is active: `curl -I` returns **3** `Set-Cookie` headers (`XSRF-TOKEN`, `<app>-session`, and a third encrypted payload cookie).

### 2. Cache the Authenticated User (`CachedEloquentUserProvider`)
Override `EloquentUserProvider::retrieveById()` to cache the user's raw database attributes as a **plain array** (never cache Eloquent Model objects — Laravel 13 disables class unserialization by default with `serializable_classes => false`):
```php
public function retrieveById($identifier): ?Authenticatable
{
    $attributes = Cache::remember("auth.user.{$identifier}", now()->addMinutes(5), function () use ($identifier): ?array {
        $model = $this->createModel()->newQuery()->where($this->createModel()->getAuthIdentifierName(), $identifier)->first();
        return $model?->getAttributes();
    });

    return $attributes === null ? null : $this->createModel()->newFromBuilder($attributes);
}
```
Always call `Cache::forget("auth.user.{$user->id}")` whenever a user is updated, disabled, deleted, or changes their password.

---

## Step 4: Versioned Server Caching (`ErpCache`) + Safe Failover

### 1. Never Use `CACHE_STORE=database` With Remote Postgres
If your cache store is `database`, every `Cache::get()` makes a WAN round-trip to Postgres — defeating the entire point of caching.

Use **Redis** (same region, `phpredis` C extension + persistent connection) with a **local file failover**, and **do not dial `127.0.0.1:6379` when `REDIS_URL` is empty** (otherwise every request waits for a timeout!):
```php
// config/cache.php
'failover' => [
    'driver' => 'failover',
    'stores' => env('REDIS_URL') ? ['redis', 'file'] : ['file'],
],
```

### 2. Versioned Group Keys (Zero Wildcard `KEYS *` Scans)
Instead of trying to delete dozens of filtered cache keys on every write, store a tiny version counter per domain (`sales`, `inventory`, `catalog`, `accounting`, `users`):
```php
final class ErpCache
{
    public static function remember(string $group, string $key, int $ttlSeconds, callable $callback): mixed
    {
        $version = (int) Cache::get("erp.ver.{$group}", 1);
        return Cache::remember("erp.{$group}.v{$version}.{$key}", now()->addSeconds($ttlSeconds), $callback);
    }

    public static function bump(string ...$groups): void
    {
        foreach ($groups as $group) {
            Cache::forever("erp.ver.{$group}", ((int) Cache::get("erp.ver.{$group}", 1)) + 1);
        }
    }
}
```
- **Read:** O(1) cache lookup.
- **Write:** `ErpCache::bump('sales', 'inventory', 'accounting')` instantly invalidates every cached list and report in those groups.
- **Laravel 13 Rule:** Always cache **plain PHP arrays** (`->all()` / `Resource::collection(...)->resolve()`), never Eloquent Models or Collections.

---

## Step 5: Database Region, Pooling, Indexes & Query Consolidation

### 1. Co-Locate App Server & Database in the Same Region
- App in **Singapore** + DB in **Tokyo** = **~75 ms per SQL query** (10 queries = 750 ms!).
- App in **Singapore** + DB in **Singapore** = **~2 ms per SQL query** (10 queries = 20 ms!).

### 2. Use Persistent Connections & Transaction/Session Pooler
- Connect via Supabase's **Shared Pooler** (`aws-0-<region>.pooler.supabase.com:5432`) with SSL (`DB_SSLMODE=require`).
- Enable `PDO::ATTR_PERSISTENT => true` (`DB_PERSISTENT=true`) so FrankenPHP workers reuse hot TLS Postgres connections instead of doing a TCP + TLS + SCRAM-SHA-256 handshake on every request.

### 3. Index Every Foreign Key, Filter & Sort Column
- PostgreSQL does **not** automatically index foreign keys. Add indexes on every `*_id`, `date`, `status`, and search column.
- Use `ilike` on PostgreSQL (and `like` on SQLite) for case-insensitive search.

### 4. Collapse Sequential Aggregates Into Single SQL Queries
Instead of running 3 separate `SUM()` queries for today, this month, and all-time:
```php
$agg = Purchase::query()
    ->selectRaw(
        'COALESCE(SUM(CASE WHEN date = ? THEN grand_total ELSE 0 END), 0) as today_total, '
        .'COALESCE(SUM(CASE WHEN date >= ? THEN grand_total ELSE 0 END), 0) as month_total, '
        .'COALESCE(SUM(grand_total), 0) as all_total',
        [$today, $monthStart],
    )
    ->first();
```
And replace deeply nested Eloquent `whereHas('a.b.c.d')` subqueries with direct SQL `JOIN`s.

### 5. Kill All N+1 Queries
Always eager-load relationships with explicit column lists (`->with(['customer:id,name,mobile', 'supplier:id,name'])`) and use `withCount(...)` / grouped aggregates instead of querying inside loops.

---

## Step 6: Frontend & Navigation Speed (Make Clicks Feel 0 ms)

Even a 90 ms server feels sluggish if every page click reloads the entire document and then fires 6 client-side `fetch('/api/...')` calls.

### 1. SSR-Preload Initial Data Into HTML
Embed cached initial data directly in the Blade view (`const PAGE_INIT = @json($pageInit ?? null);`) so the page renders **all rows immediately with 0 follow-up API calls**.

### 2. Lazy-Load Hidden Tabs
Never fetch data for Tab 2, Tab 3, and Tab 4 on page open. Load each secondary tab only when the user actually clicks it.

### 3. SPA-Style Soft Navigation (PJAX) + Hover & Idle Prefetch
In a tiny (~100-line) layout script (`erp.js`):
- **Hover Prefetch (`pointerenter`):** Start fetching the target route's HTML the moment the cursor enters a sidebar link (150–300 ms before the click lands).
- **Idle Pre-Warming (`requestIdleCallback`):** Gently pre-fetch the user's top 3–4 permitted routes one-by-one when idle (pausing whenever the user is actively navigating, and skipping on `Save-Data`).
- **Soft Swap:** On click, swap `#erp-page-content`, update `document.title` and `history.pushState`, sync active nav classes, and execute only the new page's script — **zero CSS/JS/font teardown**.
- **Instant Mutation Invalidation:** Clear the client HTML & lookup cache on any `POST`/`PUT`/`PATCH`/`DELETE` so users never see stale data.
- **Mask Uncached Waits:** Show a lightweight skeleton (`#erp-nav-skeleton`) immediately on uncached clicks so the UI always responds in < 16 ms.

---

## Step 7: Assets, Fonts & Free-Tier Cold Starts

1. **Cache-bust + 1-year `immutable` assets:** Serve `/erp/erp.css?v={{ filemtime(...) }}` with `Cache-Control: public, max-age=31536000, immutable`.
2. **Compress everything:** Let Caddy/FrankenPHP negotiate `zstd`, `br`, and `gzip` automatically.
3. **Non-render-blocking Google Fonts:**
   ```html
   <link rel="preconnect" href="https://fonts.googleapis.com">
   <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
   <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?..." onload="this.onload=null;this.rel='stylesheet'">
   ```
4. **Prevent Free-Tier Sleep:** Point UptimeRobot (free, every 5 min) to `https://your-app.com/up` (a zero-DB health endpoint) so the container stays warm 24/7.
5. **Production Autoloader:** Always build with `composer dump-autoload --optimize --classmap-authoritative --no-dev` and `APP_DEBUG=false`.

---

## Quick Production Checklist for Any Future PHP/Laravel Project

- [ ] FrankenPHP + Laravel Octane (`--workers=2`, `MAX_REQUESTS=500`, `opcache.validate_timestamps=0`, JIT enabled)
- [ ] Strip `CAP_NET_BIND_SERVICE` from `frankenphp` binary in `Dockerfile` for Render/container hosts
- [ ] `config:cache`, `route:cache`, `view:cache` on boot + `--classmap-authoritative`
- [ ] `SESSION_DRIVER=cookie` + `SESSION_ENCRYPT=true` (or same-region Redis) — **never** remote `database`
- [ ] `CACHE_STORE=failover` (`redis` → `file`, or `file` when no Redis) — **never** remote `database`
- [ ] Cached `Auth::user()` provider returning plain arrays
- [ ] App server and PostgreSQL database hosted in the **exact same region**
- [ ] `DB_PERSISTENT=true` + connection pooler + foreign-key indexes + consolidated aggregate SQL
- [ ] Versioned `ErpCache` on default reads with instant `bump()` on writes
- [ ] SSR-preloaded initial tab data + lazy-loaded secondary tabs
- [ ] PJAX soft navigation + hover & idle prefetch + instant skeleton on uncached routes
- [ ] `zstd`/`br`/`gzip` + 1-year `immutable` cache headers on versioned assets + non-blocking fonts
- [ ] UptimeRobot pinging `/up` every 5 minutes (if on a sleeping free tier)
