# Portable backend

Admin panel, form API, database, email and uploads in one folder.
Needs PHP 8.1+, MySQL or MariaDB, Apache.

## Naye project mein lagana

1. Poora `backend` folder website ke root mein copy karein.
2. `backend/.env.example` ko copy karke `backend/.env` banayein aur bharein:
   `APP_URL` (website ka address), `APP_KEY` (koi lambi random string), `DB_*`, aur `SMTP_*`, `MAIL_*`.
   Purane project ki `.env` copy ho gayi ho to use zaroor badlein.
3. `backend/config.php` mein project ka naam, dropdown lists aur forms badlein.
4. Database aur admin banayein:
   `php backend/database/setup.php --admin=yourname`
   Pehla account **Super Admin** banta hai. Teen role: **Super Admin** (sab), **Admin** (sirf User bana sakta hai), **User** (sirf dekh sakta hai: na add, edit, delete, download). Password sirf Super Admin badal sakta hai (apna: upar right menu; dusron ka: **Users** page). Password bhool jao to isi command me `--super` lagao.
5. (Agar `vendor` folder copy nahi hua) `backend` ke andar `composer install`.
6. Admin panel: `https://yoursite.com/backend/`

Purane project ka `uploads/`, `storage/logs/` aur `database/seed-content.php` naye project mein delete kar dein.

## Frontend jodna

Page ka naam `.php` hona chahiye. Sabse upar:

```php
<?php require __DIR__ . '/backend/init.php'; ?>
```

`<head>` mein:

```php
<link rel="stylesheet" href="<?= backend_asset('assets/forms.css') ?>">
```

Form:

```php
<form data-ajax method="post" action="<?= form_action() ?>">
  <?= form_guard_fields() ?>
  <input type="hidden" name="form" value="contact">
  <input name="name" placeholder="Name" required>
  <input name="phone" placeholder="Phone" required>
  <input name="email" type="email" placeholder="Email">
  <textarea name="message" placeholder="Message" required></textarea>
  <button type="submit">Send</button>
  <p class="form-msg"></p>
</form>
<script src="<?= backend_asset('assets/forms.js') ?>" defer></script>
```

Newsletter ke liye `value="newsletter"` aur sirf `email` field.

## Naya form ya field

`config.php` ke `forms` mein likhein. Field types: `name`, `phone`, `email`, `text`, `choice`, `future_date`.
Naye field ke liye database badalne ki zaroorat nahi. Jo field config mein nahi hai, wo save nahi hota.

Dropdown: `<select name="service"><?= choice_options_html('services') ?></select>`

## Blog aur products

Zaroorat na ho to `config.php` mein `'modules' => []`.
Zaroorat ho to data aise lein: `published_posts(6)`, `db_all(PRODUCT_SELECT . " WHERE p.status = 'published'")`,
aur content dikhate waqt `clean_html()`, images ke liye `media_url()`.

`/blog/slug` jaise URL ke liye website ke root `.htaccess` mein:

```
RewriteEngine On
RewriteRule ^blog/([a-z0-9-]+)/?$ blog-post.php?slug=$1 [L,QSA]
RewriteRule ^products/([a-z0-9-]+)/?$ product.php?slug=$1 [L,QSA]
```

`blog-post.php` aur `product.php` website ke apne page hain (design wahin hota hai).

## Custom pages (`/slug`)

Module `pages`. Website mein `page.php` banayein (design wahin) aur root `.htaccess` mein sabse aakhir ke rules mein:

```
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^([a-z0-9-]+)/?$ page.php?slug=$1 [L,QSA]
```

Website ki apni files aur folders ke naam slug ke liye apne aap reserved rehte hain.

## Zaroori

- `.env` kabhi git mein commit ya kisi ko share na karein.
- Folder ka naam badal sakte hain (jaise `panel`). Code apne aap us naam ke URL banata hai.
- Live par `APP_ENV=production` rakhein.
