# รัน Krikkit ในเครื่องด้วย MAMP

ใช้ได้ทั้ง MAMP บน Windows (MySQL 5.7) และ MAMP บน Mac (MySQL 8.0) เทสต์อัตโนมัติรันบนทั้งสองรุ่นทุกครั้งที่ push

## ต้องมี

- MAMP ที่มี PHP 8.4 (MAMP 5.0.8 บน Windows หรือ MAMP 7.6 ขึ้นไปบน Mac) โปรเจกต์ต้องใช้ PHP 8.4.1 ขึ้นไป
- เปิด extension ใน php.ini ของ PHP 8.4 ที่ MAMP ใช้: `intl`, `gd`, `zip`, `bcmath`, `pdo_mysql`, `fileinfo`, `mbstring`
- Composer และ Node.js 22 ขึ้นไป
- อินเทอร์เน็ตตอน build และตอนใช้ Lab เพราะ build ดึงฟอนต์ และหน้าตัวอย่างใน Lab โหลดแพ็กเกจจาก esm.sh และ registry.npmjs.org ในเบราว์เซอร์

## ขั้นตอน

1. สร้างฐานข้อมูล `krikkit` แบบ `utf8mb4_unicode_ci` ใน phpMyAdmin ของ MAMP
2. ในโฟลเดอร์โปรเจกต์:

```
composer install
copy .env.example .env
php artisan key:generate
npm ci
npm run build
php artisan serve --port=8892
```

   บน Mac ใช้ `cp` แทน `copy` และใช้ `php` ของ MAMP เช่น `/Applications/MAMP/bin/php/php8.4.x/bin/php`

3. เปิด http://localhost:8892/install แล้วทำตามตัวติดตั้ง
   - ขั้น Database: host `127.0.0.1` port `3306` บน Windows หรือ `8889` บน Mac ชื่อผู้ใช้และรหัสของ MySQL ใน MAMP (ค่าเริ่มต้นของ MAMP มักเป็น `root` / `root`)
   - ขั้น License: เว้นว่างแล้วกดข้ามได้ ผูกคีย์ทีหลังที่ Settings → License
4. ตัวติดตั้งรัน migration และ seeder ให้ แล้วพาไปหน้า login

## ข้อควรรู้

- เปิดแอปด้วย `localhost` หรือ `127.0.0.1` เท่านั้น หน้าตัวอย่างใน Lab ใช้โดเมน `*.runtime.localhost` ซึ่งทำงานเฉพาะเมื่อแอปเปิดจาก localhost และ `APP_ENV=local`
- ตัวติดตั้งตั้ง `APP_ENV=local` และ `APP_DEBUG=true` ให้เองเมื่อเปิดจาก localhost ถ้าติดตั้งบนโดเมนจริงจะตั้งเป็น `production`
- ถ้าใช้ Apache ของ MAMP แทน `php artisan serve` ให้ชี้ Document Root ไปที่โฟลเดอร์ `public` และเปิดผ่าน `http://localhost:<port ของ MAMP>`

## รันเทสต์บนเครื่อง

สร้างฐานข้อมูลว่างชื่อ `krikkit_test` (ผู้ใช้เดียวกับใน .env ต้องมีสิทธิ์) แล้วรัน:

```
php artisan test
```

เทสต์ใช้ฐานข้อมูล `krikkit_test` เสมอ (ตั้งไว้ใน phpunit.xml) และล้างข้อมูลในนั้นทุกครั้ง จึงไม่แตะฐานข้อมูล `krikkit` ที่แอปใช้
