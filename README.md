# Bellaby Backend

واجهة برمجية (Laravel 13، بدون واجهات عرض) لنظام إدارة التوزيع والمندوبين. عقد الواجهات في [docs/openapi.yml](docs/openapi.yml)، وكل المسارات تحت `/api/v1`.

## التشغيل على Laragon

المتطلبات: PHP 8.3 وComposer وMySQL 8.4.

```sh
composer install
cp .env.example .env
php artisan key:generate
mysql -uroot -e "CREATE DATABASE bellaby; CREATE DATABASE bellaby_testing"
php artisan migrate
php artisan db:seed --class=RolesAndPermissionsSeeder   # الأدوار والصلاحيات من العقد؛ آمن للإعادة
php artisan app:create-user you@example.com             # أول حساب، انظر «أول مستخدم»
php artisan serve
```

سجل الطلبات والاستعلامات محلياً: `/telescope`.

## Docker

يحتاج ملف `.env` فيه `APP_KEY`. قاعدة البيانات وRedis داخل الحاويات ومستقلان عن Laragon.

```sh
docker compose up -d --build                          # تشغيل، وبعد كل تعديل على الكود
docker compose run --rm dev php artisan test          # الاختبارات على الكود الحالي
docker compose logs -f app
docker compose down                                   # إيقاف مع الاحتفاظ بالبيانات
```

| الخدمة | العنوان | تغيير المنفذ |
|---|---|---|
| API | http://localhost:8030 | `DOCKER_WEB_PORT` |
| MySQL | `127.0.0.1:3320`، المستخدم `bellaby` وكلمة المرور `secret` | `DOCKER_DB_PORT` |

هذه الإعدادات للتطوير المحلي فقط.

## ربط الفرونت (أول تشغيل بـ Docker)

المطلوب: Docker Desktop فقط، ولا حاجة لـ PHP على الجهاز.

1. انسخ `.env.example` إلى `.env`.
2. ولّد مفتاح التطبيق وضعه في `.env` عند `APP_KEY=`:

   ```sh
   docker compose build app
   docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show
   ```

3. أضف في `.env` إعدادات Clerk من **نفس تطبيق Clerk الذي يستعمله الفرونت**:

   | المتغير | القيمة |
   |---|---|
   | `CLERK_SECRET_KEY` | المفتاح السري (مطلوب) |
   | `CLERK_AUTHORIZED_PARTIES` | عنوان الفرونت، مثل `http://localhost:3000`؛ أكثر من عنوان بفواصل |
   | `CLERK_JWT_KEY` | المفتاح العام PEM (اختياري) |
   | `CLERK_INVITATION_URL` | صفحة التسجيل في الفرونت التي يفتحها رابط الدعوة، مثل `http://localhost:3000/sign-up` (اختياري) |

4. شغّل: `docker compose up -d --build`. الـ migrations والأدوار تُنفَّذ تلقائياً.
5. أنشئ [أول مستخدم](#أول-مستخدم).
6. من الفرونت: أرسل توكن جلسة Clerk في `Authorization: Bearer <token>`، وجرّب `GET http://localhost:8030/api/v1/me`.

بعد كل `git pull`: `docker compose up -d --build`. المسارات غير المبنية بعد ترد 501.

**دخول المندوب (التطبيق):** مع `OTP_DRIVER=log` لا يُرسل الرمز، بل يُكتب في السجل: `docker compose logs -f app`.

## أول مستخدم

لا أحد يسجّل نفسه: الحساب يُنشأ أولاً بالإيميل، ثم يدخل صاحبه بـ Clerk بالإيميل نفسه (تصله [دعوة](#دعوات-الموظفين) إن ضُبط `CLERK_SECRET_KEY` وعمل الطابور، ويدخل من رابطها). بدون ذلك يُرفض الدخول بـ `account_not_provisioned`.

```sh
docker compose exec app php artisan app:create-user you@example.com   # على Docker
php artisan app:create-user you@example.com                           # على Laragon
```

الدور الافتراضي `it`، وهو يدير الحسابات. لتجربة شاشات دور آخر استعمل إيميلاً آخر مع `--role`، مثل `--role=logistics` أو `--role=sales_manager`. و`--name` لتحديد الاسم. حسابات الوكلاء والمندوبين تُنشأ من الواجهة.

## حسابات تجريبية

حساب لكل دور، لتجربة الشاشات. للتطوير المحلي فقط: يرفض العمل ما لم يكن `APP_ENV=local`، أو مع مفتاح Clerk غير تجريبي. رمز هذه الإيميلات معروف للجميع، فلا تستعمله على خادم يصله غيرك.

```sh
docker compose exec app php artisan app:create-demo-accounts   # على Docker
php artisan app:create-demo-accounts                           # على Laragon
```

- **الويب:** 11 حساباً بإيميلات Clerk التجريبية مثل `demo.logistics+clerk_test@example.com`.
- **الدخول:** بالإيميل ثم الرمز `424242`؛ لا كلمة سر ولا يصل أي إيميل.
- **مشتركة:** الحسابات واحدة لكل من يستعمل تطبيق Clerk نفسه، وإعادة تشغيل الأمر لا تغيّرها.
- **المندوب:** يُنشأ فقط مع `--rep-phone=+9639XXXXXXXX`، ويدخل من التطبيق.
- السوبرفايزر والوكيل والمندوب يأخذون المحافظات الموجودة **وقت إنشاء الحساب**؛ أضف المحافظات قبل الأمر، أو عيّنها بعده من الواجهة.

## دعوات الموظفين

عند إضافة حساب ويب (من الواجهة أو بـ `app:create-user`) تصله دعوة Clerk بالإيميل. المندوب لا دعوة له: يدخل برقمه من التطبيق.

- **طريقة الدخول:** «متابعة مع Google» أو الإيميل مع رمز. لا كلمة سر.
- **في لوحة Clerk:** كلمة السر مطفأة ووضع التسجيل **Restricted** حتى لا يسجّل إلا المدعوّون. هذا مضبوط على نسخة التطوير؛ اضبط الاثنين على نسخة الإنتاج، ومعهما مفاتيح Google OAuth خاصة بكم.
- **في الفرونت:** إن ضُبط `CLERK_INVITATION_URL` يصل الرابط إليه ومعه `__clerk_ticket`، وعلى الصفحة إتمام التسجيل به (`<SignUp />` يفعل ذلك). وإن تُرك فارغاً تُستعمل صفحة Clerk.
- **الإرسال في الخلفية:** يلزم عامل الطابور. Docker يشغّله، وعلى Laragon: `php artisan queue:work`.
- **إعادة الإرسال** (الدعوة تنتهي بعد شهر): `php artisan app:invite-user you@example.com`.
- تعطيل الحساب يلغي الدعوة المعلّقة. وتغيير الإيميل يلغيها ويرسل دعوة للإيميل الجديد، حتى لو كان صاحبه قد سجّل دخوله من قبل.

## فحص الكود

```sh
composer test      # الاختبارات بالتوازي على bellaby_testing، ثم نسبة تغطية العقد
composer lint      # تنسيق Pint
composer analyse   # فحص Larastan
```
