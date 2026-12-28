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

## فحص الكود

```sh
composer test      # الاختبارات بالتوازي على bellaby_testing، ثم نسبة تغطية العقد
composer lint      # تنسيق Pint
composer analyse   # فحص Larastan
```
