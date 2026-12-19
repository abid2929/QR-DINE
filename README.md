# QR Dine: QR & NFC table ordering for restaurants and cafés

Customers scan the QR code (or tap the NFC tag) on their table and the menu opens on their phone. They order, **pay first** (bKash, Nagad, bank or cash at the counter), and the order goes to the kitchen screen only after staff confirm the payment. A 7-day stamp card, weekly emails and an AI menu assistant bring them back.

**Live demo (customer page, runs in your browser with sample data):** https://abid2929.github.io/QR-DINE/live/  
**Showcase page:** https://abid2929.github.io/QR-DINE/

> **Demo brand:** "QR Dine Café" and every customer, number and order here is sample data. Food photos are from Unsplash.

![Customer flow](screenshots/phone-1.jpg)
![Menu, checkout, payment proof and profile](screenshots/phone-2.jpg)

## Features

**Customer page (phone-first, English)**
- Photo menu with banners, category circles, search and best sellers
- One-time sign-up per phone (name, mobile, Gmail). After 30 days: just the number **or** Gmail
- Animated welcome on first visit and "Welcome back" on later visits
- Offer popup on entry (e.g. Winter Offer), editable from admin
- Pay first: bKash / Nagad with QR, number with Copy and a Merchant / Agent / Personal label; bank transfer; or cash at the counter
- Payment proof: TrxID, a screenshot or the last 4 digits
- Live order status, shared "My order" view for the whole table, call staff / water / receipt
- Inside tables are numbered; outside QR/NFC points have no number, so the customer writes where they are sitting
- Profile with photo, stamp card, details and order history
- 7 days in a row = a free treat. Miss a day and the count restarts, plus a friendly reminder email
- AI assistant (Google Gemini, optional; a simple built-in helper works without a key)
- Mini games with a daily leaderboard, Wi-Fi card, reviews

**Admin panel (`/admin/`, Bangla labels)**
- Payment check: approve to send the order to the kitchen ("cash received" for cash), with screenshot preview
- Orders, menu with photo upload, tables + printable QR cards + NFC links
- Customers: photo cards, search, spend, favourite items, full history, CSV export
- Payment settings: numbers, account type, account name, QR image upload, bank details, cash on/off
- Stamp card rules, Friday email to every customer, reminder emails, offer popup, AI key

**Kitchen screen (`/kitchen/`)**: three columns (new, cooking, ready) with a sound alert.

![Admin dashboard](screenshots/admin-dashboard.jpg)
![Customers](screenshots/admin-customers.jpg)
![Tables and QR](screenshots/admin-tables-qr.jpg)
![Kitchen](screenshots/kitchen.jpg)

## Install (cPanel or any PHP host)

1. Needs **PHP 8.1+** with PDO SQLite (standard on cPanel). No database setup and no build step.
2. Upload the files to a folder (for example `public_html/order/`) and open it once. The SQLite database is created in `data/` automatically.
3. Open `/admin/`, then go to **টেবিল ও QR** to print the QR cards, or copy the table link onto an NTAG213/215 NFC sticker with the free "NFC Tools" app.
4. Kitchen screen: `/kitchen/` (PIN `1234`, change it in settings).

### Demo mode
`inc/core.php` has `define('DEMO', true)`. In demo mode the admin opens **without a password** and sample customers and orders are added. **For a real shop set it to `false`** before the first visit; the admin password is then `admin123`, so change it in settings right away.

Emails use PHP `mail()`, which works on most cPanel hosts. Optional: run `php cron.php` once a day from Cron Jobs.

## Tech
PHP 8 + SQLite, vanilla JavaScript and CSS, no frameworks. QR codes by [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) (MIT). bKash/Nagad marks belong to their owners and are shown only to label the payment options.

---
Designed & developed by [Abid Islam](https://www.linkedin.com/in/abid-islam-a926ab2b5/)
