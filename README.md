# TSAPER SHOP

Responsive PHP and SQLite shop for clothing and cosmetics, with English and Kinyarwanda storefront text, stock-aware carts, WhatsApp checkout, admin product/category management, and sales reports.

The shop is located in **NYAGATARE Near Bus Park**.

## Setup with XAMPP

1. Start Apache. MySQL is not used.
2. Enable `pdo_sqlite` in the PHP configuration used by Apache (for XAMPP, uncomment `extension=pdo_sqlite` in `php.ini`) and restart Apache.
3. On first request, the application creates `storage/tsaper-shop.sqlite` and initializes its schema. It imports the supplied shop sample into an empty catalog, including products, photos, customer, and order history. Sample administrator credentials and expired password-reset tokens are not imported; the local `admin` / `admin123` and `manager` / `manager123` accounts remain available. Ensure PHP can write to `storage/`. The SQLite file is blocked from direct web access. Set the `SQLITE_PATH` server environment variable to use a different database file; for security, keep custom database files outside the public web root.
4. The sample is imported only once and only when the SQLite database has no products, orders, or buyer accounts. Existing MySQL data is not automatically migrated; back it up and export it before switching from MySQL.
5. Ensure the project directory is writable by Apache so product photos can be saved in `uploads/`.
6. Visit the project in a browser. Open `/admin/`. The included seed data creates a default administrator (`admin` / `admin123`) and a manager account (`manager` / `manager123`), and you can change their email addresses or passwords from the **Profile** link after signing in. Administrators can add manager accounts and choose each manager's additional access from **Managers**: product/stock management, category management, and sales reports. These permissions can also be changed for existing managers. Users with product/stock access can record incoming stock from **Products & Stock** by selecting a product and quantity, without editing its details. All managers can process orders and record in-store sales from **Orders**. Orders record the staff account that created and last processed them; administrators can filter order records and reports by user.

Online orders are recorded and stock is reduced when the customer submits checkout, then the order details open in WhatsApp to **+250 792 359 800**. Checkout customers choose MoMo Pay (**536580**, MASENGESHO Pacifique) or eKash MoMo (**+250 792 359 800**, MASENGESHO Pacifique); the selected payment recipient is included in the WhatsApp order. Payment is arranged manually with the shop; checkout does not charge the customer. In-store sales are recorded from **Orders**, immediately marked delivered, attributed to the signed-in staff account, and deducted from stock. Admin reports include daily, weekly, monthly, and yearly views with overall totals, category performance, and popular products. Popular storefront recommendations are ranked from non-cancelled order quantities.

New products require one JPEG, PNG, or WebP cover photo and at least two additional photos (up to eight photos total, maximum 5 MB each). The cover is managed separately and is used as the storefront image. Customers can open a product detail page from its photo or name, browse the product gallery, read its description in English or Kinyarwanda, and choose **Add to cart** or **Order now**. Existing products retain their current cover unless a replacement is uploaded; the gallery table is created and backfilled automatically on application startup.

The app uses relative links and works in a project subdirectory such as `http://localhost/TSAPERSHOP/`. Apache URL rewriting is enabled in `.htaccess` for category and product pages; `/robots.txt` and `/sitemap.xml` are generated from the active categories and products. For production, set `SITE_URL` in the web-server environment to the public application URL (including a subdirectory if applicable), for example `SetEnv SITE_URL https://shop.example.com` in the site's Apache configuration. Without it, the sitemap and robots file use the validated current request host, which supports local XAMPP testing.

Public shop pages provide canonical URLs and search metadata; active categories have their own descriptive titles and are linked from the storefront navigation and sitemap. Public pages also identify the shop using Organization and WebSite structured data. After deploying to a publicly accessible domain with `SITE_URL` set, verify the domain in Google Search Console and submit `https://your-domain.example/sitemap.xml`. Google decides automatically whether to show category sitelinks for a brand search; these improvements help it understand the site but cannot guarantee a particular search-result layout or timing.

Customers can optionally create an account or sign in from **My account**. Signed-in purchases appear in their order dashboard with item details and status progress. Guest checkout remains available without registration; guests can look up order status from **My account** using the order number and the phone number entered at checkout. Order tracking shows order progress, with completion indicated when staff mark the order delivered.

## Android and iOS apps with Capacitor

The Capacitor project wraps the live PHP shop at `https://rwandanzizagroup.rw`; the website and its SQLite database must remain online, and the app requires an internet connection. This is a remote website wrapper rather than a bundled/offline copy of the PHP application. Capacitor's `server.url` setting is intended for development/live reload and is not recommended by Capacitor for production store builds. The Android and iOS launcher icons are generated from the root `logo.png`. Review the current Google Play and Apple App Store requirements before submitting this kind of app.

Install Node.js 22 or newer, then from the project root install the dependencies and sync the included native projects:

```sh
npm install
npx cap sync
```

Open the native projects with `npm run cap:open:android` or `npm run cap:open:ios`. If you intentionally remove a platform folder and need to recreate it, run `npx cap add android` or `npx cap add ios` before syncing. Android builds require Android Studio and its SDK. The iOS project files can be generated on Windows, but building and signing the iOS app requires macOS with Xcode. Before publishing, confirm the app ID `rw.rwandanzizagroup` is available and appropriate for your store accounts. If the website domain changes, update `capacitor.config.json` and `www/index.html`, then sync the native projects.

The debug APK is signed with Android's test key and may trigger unknown-source or Play Protect checks when sideloaded. The app cannot suppress or bypass those security checks, and no sideloaded build can be guaranteed warning-free. For wider distribution, build a release signed with the publisher's own protected key and distribute through Google Play testing or production; Play Protect still makes the final decision.

## Contact form and Gmail SMTP

The storefront navigation includes a separate category bar and a Contact page with WhatsApp and email options. The email form uses PHPMailer; install its locked dependency from the project root with `composer install`.

To enable email delivery with Gmail, first enable 2-Step Verification on the Gmail account and create a new Google App Password. Do not use the account's normal Gmail password or reuse an app password shared elsewhere. For XAMPP, copy `.env.example` to `.env` in the project root, then set the values there. The application reads `.env` automatically; `.env` is ignored by Git and must never be committed:

```ini
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USERNAME=mapaci25@gmail.com
SMTP_PASSWORD="your newly generated Google App Password"
```

Keep the Gmail address in `SMTP_USERNAME` as the authenticated sender. By default, contact form messages go to the email address or addresses set for administrator accounts under **Admin → Profile**. Set `CONTACT_EMAIL_TO` in `.env` only if you need to override the administrator recipients. After saving `.env`, reload the Contact page. The form is enabled once PHPMailer, SMTP credentials, and at least one valid administrator recipient are configured. After a contact message is delivered, the sender receives an automatic acknowledgement asking them not to reply to it.
