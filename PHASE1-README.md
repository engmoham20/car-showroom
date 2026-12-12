# المرحلة 1: التأسيس، تسجيل الدخول، المستخدمون، الأدوار والصلاحيات

هذه الحزمة تُنسخ فوق مشروع Laravel 12 جديد (لا تحتوي vendor).

## التثبيت

```bash
composer create-project laravel/laravel car-showroom "^12.0"
cd car-showroom
composer require livewire/livewire spatie/laravel-permission

# انسخ محتويات هذا الملف المضغوط فوق مجلد المشروع (وافق على الاستبدال)

php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
```

1. أنشئ قاعدة بيانات MySQL باسم `car_showroom` (مثلاً من phpMyAdmin).
2. عدّل `.env` بالقيم الموجودة في `.env.phase1.example`.
3. نفّذ:

```bash
php artisan migrate --seed
npm install
npm run build        # أو: npm run dev أثناء التطوير
php artisan serve
```

عند `--seed` يُنشأ مدير النظام. إن تركت `ADMIN_PASSWORD` فارغة تُطبع كلمة مرور مولدة مرة واحدة في الطرفية، فاحفظها.

## الاختبارات

```bash
php artisan test
```

## ما تحتويه المرحلة

- تسجيل الدخول باسم المستخدم أو البريد، إظهار/إخفاء كلمة المرور، تذكرني، حد 5 محاولات فاشلة.
- المستخدمون: إضافة، تعديل، تفعيل/تعطيل، إعادة تعيين كلمة المرور، حذف (Soft Delete)، بحث وفلاتر.
- الأدوار والصلاحيات (Spatie): مصفوفة صلاحيات لكل وحدة، وقوالب أدوار جاهزة (مبيعات، تأجير، أمين الصندوق، محاسب).
- حماية Backend: Gate + `can:` على المسارات + تحقق داخل كل عملية Livewire.
- قواعد حماية: لا حذف/تعطيل الذات، لا حذف آخر مدير فعّال، غير المدير لا يدير حساب المدير ولا يمنح صلاحيات لا يملكها.
- سجل نشاطات غير قابل للتعديل أو الحذف، وشاشة عرضه مع فلاتر.
- الملف الشخصي وتغيير كلمة المرور.
- تخطيط RTL موحد: Sidebar قابل للطي، Topbar، وضع داكن، إشعارات منبثقة.

## ملاحظات

- الصلاحيات لجميع الوحدات القادمة مُسجلة مسبقاً في `PermissionRegistry`، وتظهر في شاشة الأدوار.
- أُضيفت صلاحية `view_all` لبعض الوحدات لعرض كل السجلات مقابل سجلات المستخدم فقط.
- تصدير Excel يعتمد على PhpSpreadsheet؛ وتصدير PDF يتطلب حزمة mPDF. يلزم تفعيل امتدادات PHP: mbstring وGD وzip وXML.
