# Tajweed Platform

منصة لدروس التجويد الفردية. تتكون من Laravel 12 وMariaDB وواجهة React/Vite، وتستخدم جلسات Sanctum وملفات تعريف ارتباط مع CSRF. تُحفظ مواعيد الدروس في UTC وتُعرض بتوقيت عمّان. مسارات اللوحات هي `/admin` و`/teacher` و`/parent` و`/student` و`/child`.

## التثبيت المحلي

- ثبّت اعتماديات الخادم من `backend` باستخدام `composer install`، والواجهة من `frontend` باستخدام `npm ci`.
- أنشئ ملف `backend/.env` من المثال المحلي. اضبط مفتاح التطبيق عبر `php artisan key:generate` للتثبيت الجديد. اضبط `DB_CONNECTION=mysql` و`DB_HOST` و`DB_PORT` و`DB_DATABASE` و`DB_USERNAME` و`DB_PASSWORD`. استخدم `SESSION_DRIVER=database`.
- طابق `APP_URL` و`FRONTEND_URL` و`SANCTUM_STATEFUL_DOMAINS` مع المضيفين والمنافذ الفعلية. اضبط `VITE_API_URL` في الواجهة على عنوان Laravel. ابدأ الخادم بـ `php artisan serve` والواجهة بـ `npm run dev`.
- راجع `php artisan migrate:status`. استخدم مسارات الهجرات الموافق عليها على قاعدة قائمة. لتثبيت معزول نظيف، استبعد ترحيل `create_levels_table` القديم من قائمة الملفات.

```powershell
$paths = Get-ChildItem database/migrations/*.php |
    Where-Object Name -NotLike '*create_levels_table*' |
    ForEach-Object { 'database/migrations/' + $_.Name }
$arguments = $paths | ForEach-Object { '--path=' + $_ }
php artisan migrate @arguments
```

شغّل `php artisan schedule:work` محليًا أو `schedule:run` كل دقيقة في النشر لإتمام الحجوزات وانتهاء الاشتراكات والتذكيرات. استخدم بريدًا غير خارجي مثل `MAIL_MAILER=array` في الاختبارات.

## الحسابات والبيانات

- الأدمن يراجع المعلّمين والأوصياء والمنهج والتقارير. صلاحية الاطلاع على بلاغات السلامة محصورة بالأدمن النشط المصرّح له عبر `SAFETY_SUPPORT_USER_IDS`.
- الحساب المستقل يملك بيانات دخول. الطالب البالغ المؤهّل يحجز لنفسه ويكون الدافع والمستفيد في الاشتراك. الطالب المستقل القاصر يدخل الواجهة التعليمية.
- لوليّ الأمر المعتمد حتى أربعة أطفال مُدارين. الطفل المُدار بلا بريد أو كلمة مرور، وتحدّد الجلسة على الخادم الطفل الفعلي. رمز وليّ الأمر مطلوب للخروج، وتُلغى صلاحية سياق الطفل عند تغيير الوصول.
- تدل `subscriptions.owner_id` على المستفيد. تدل `payments.payer_id` على الدافع، و`checkout_child_id` هو معرّف المستفيد في بيانات Checkout سواء كان طفلًا أم بالغًا. يحدّد `bookings.student_id` الطالب و`booked_by_id` صاحب الحجز. العرض يتبع معلّمًا ودرسًا من المنهج. يرتبط التقرير والتقييم بالحجز.
- في النموذج القديم كان لدى بعض الطلاب المرتبطين بيانات دخول، وامتلك أولياء الأمور اشتراكات يستخدمها أطفالهم. يحتفظ التطبيق بالملكية والسجل المالي القديم، ويشترط إثبات الإدارة الفعلية للوصول في النموذج الجديد.

## البيانات التجريبية

على قاعدة اختبار MariaDB معزولة باسم `tajweed_demo_test_<12 hex digits>`، استخدم `APP_ENV=testing` واضبط محليًا `DEMO_DATA_PASSWORD` و`DEMO_PARENT_PIN`. لا تحفظهما في Git. على قاعدة فارغة فقط، أنشئ أدمن اختبار عبر `AdminSeeder` بالقيم المحلية، ثم شغّل `SubscriptionPlanSeeder` و`CurriculumSeeder`. نفّذ صراحةً:

```powershell
php artisan db:seed --class=DemoDataSeeder
```

الحسابات التمثيلية هي `demo.parent.01@example.test` لولي أمر معتمد، و`demo.parent.10@example.test` لطلب قيد المراجعة، و`demo.teacher.01@example.test` لمعلّم معتمد، و`demo.student.31@example.test` لطالب بالغ، و`demo.student.71@example.test` لطالب مستقل قاصر. استخدم كلمة المرور المحلية المعيّنة. يدخل الطفل من قائمة أطفال ولي الأمر باستخدام الرمز المحلي للعودة. ملفات الهوية والمراسلات والدفعات غير التجريبية تمنع التحديث. `DEMO_DATA_PREVIOUS_PASSWORD` اختياري عند تدوير كلمة مرور مجموعة معروفة سابقًا.

قبل أي تحديث لقاعدة التطوير، تثبّت من مصدر الصفوف ومن أن استبدالها مصرح به. خذ نسخة كاملة بـ `mysqldump --single-transaction`، واستعدها إلى قاعدة معزولة، وقارن بصمة تصدير النسختين وخط الأساس للأدمن والمنهج والخطط. سجّل الاختلافات قبل أي حذف. في تدقيق المرحلة السابعة ظهرت 3 عروض بأرقام 329 و330 و331 خارج دفعة التوليد المعروفة ولم يُطبّق الاستبدال على `tajweed_db`.

## API والاختبارات

المسارات الكاملة في `routes/api.php` ويمكن عرضها بـ `php artisan route:list --path=api`.

| الوظيفة | المسار |
|---|---|
| الهوية والجلسة | `GET /api/account/me` و`GET /api/account/family-mode` |
| تغيير كلمة المرور وإلغاء الجلسات الأخرى | `PATCH /api/account/password` |
| الأطفال واعتماد ولي الأمر | `/api/account/children` و`/api/account/parent-verification` |
| رمز ولي الأمر وتبديل الوضع | `/api/account/family-mode/pin` و`/children/{child}` و`/exit` تحت بادئة وضع الأسرة |
| ملخّص اللوحة والتقدّم | `GET /api/account/dashboard` و`GET /api/account/progress` |
| الاشتراك والدفع والحجز والتقييم | `/api/account/students/{student}/subscriptions` و`/checkout` و`/bookings` و`/bookings/{booking}/review` |
| تأكيد Stripe الموقّع | `POST /api/stripe/checkout-webhook` |
| الإشعارات | `/api/notifications`، ونسخة تعليمية مقيّدة تحت `/api/account/family-mode/notifications` |
| البلاغات السرية | `POST /api/account/safety-reports`، والقراءة المخوّلة تحت `/api/admin/safety-reports` |

شغّل `php artisan test --do-not-cache-result` و`npm run lint` و`npm run build`. لاختبار التوليد شغّل `php artisan test --filter=DemoDataTest --do-not-cache-result` على قاعدة MariaDB معزولة وفارغة. طلبات Postman في `postman/collections`.

## سجل جاهزية الإنتاج

| البند | الحالة |
|---|---|
| Stripe Test Mode وwebhook | واجهة Checkout واختبارات توقيع وتفعيل ومنع تكرار بمحاكاة. مطلوب اعتماد أهلية الحساب الفعلي وتهيئة `STRIPE_TEST_SECRET` و`STRIPE_TEST_WEBHOOK_SECRET` وتنفيذ تجربة خارجية آمنة. |

## اختبار شراء الاشتراك عبر Stripe Sandbox

استخدم حساب طالب بالغ موثّق وخطة JOD نشطة في قاعدة اختبار معزولة. شغّل Laravel والواجهة بهذه القاعدة. يجب أن تتضمن القاعدة ترحيلات الاشتراكات والدفع الحالية. اختبار تأكيد الحجز نفسه يتطلب ترحيل إيصال الحجز على القاعدة المعزولة.

1. اختر Sandbox الصحيح من Stripe Dashboard. ضع مفتاح الخادم التجريبي الذي يبدأ بـ `sk_test_` في `STRIPE_TEST_SECRET` داخل `backend/.env` المحلي. اضبط `FRONTEND_URL` على أصل الواجهة الفعلي، مثل `http://localhost:5173`، واضبط `APP_URL` و`SANCTUM_STATEFUL_DOMAINS` و`VITE_API_URL` حسب منافذ التشغيل. احتفظ بالمفاتيح في إعدادات الخادم المحلية.
2. ثبّت [Stripe CLI الرسمي](https://docs.stripe.com/cli/install)، ثم اختر نفس الـSandbox عند تسجيل الدخول وشغّل الاستماع في طرفية خاصة. استبدل المنفذ إذا كان Laravel يعمل على منفذ آخر.

   ```powershell
   stripe login
   stripe listen --events checkout.session.completed,checkout.session.expired,checkout.session.async_payment_succeeded,checkout.session.async_payment_failed,payment_intent.payment_failed --forward-to http://localhost:8000/api/stripe/checkout-webhook
   ```

3. ضع سر توقيع المستمع في `STRIPE_TEST_WEBHOOK_SECRET` داخل إعدادات Laravel المحلية. اترك المستمع قيد التشغيل. نفّذ `php artisan config:clear` من مجلد `backend` وأعد تشغيل خادم الاختبار عند تغيير الإعدادات.
4. ابدأ الشراء من `/pricing` أو من مراجعة حجز لطالب بلا رصيد. افحص Checkout Session من الـSandbox نفسه. تحقق من أن `livemode=false`، و`currency=jod`، والمبلغ مطابق للعرض المحفوظ. مثال التحويل `18.750 JOD → 18750` فلسًا. تتحقق الخدمة من توافق دقة السعر وتتوقف عند القيمة غير المتوافقة. توافر JOD يتوقف أيضًا على حساب Stripe ووسيلة الدفع.

| السيناريو | التحقق |
|---|---|
| انتظار الدفع | افتح الجلسة واتركها مفتوحة دون إدخال البطاقة. راجع محاولة الدفع محليًا وتحقق من حالة الانتظار وغياب الاشتراك. |
| الرفض | استخدم بطاقة الرفض العامة المنشورة في [دليل Stripe التجريبي](https://docs.stripe.com/testing#declined-payments). يجب أن يبقى الاشتراك بلا تفعيل وأن تظل الجلسة قابلة للمحاولة مجددًا إذا بقيت مفتوحة. |
| الرجوع والإلغاء | ارجع من Checkout إلى الموقع. يعرض الموقع حالة الرجوع مع بقاء الدفع معلقًا. لاختبار انتهاء الجلسة، استخدم `stripe checkout sessions expire <cs_test_id>` على الجلسة المفتوحة في الـSandbox نفسه، وتحقق من وصول `checkout.session.expired` وانتقال المحاولة إلى `cancelled`. |
| النجاح | استخدم بطاقة نجاح من [دليل Stripe التجريبي](https://docs.stripe.com/testing#cards). تحقق من استجابة webhook بـ204 وظهور الاشتراك المحفوظ ورصيده وتاريخ انتهائه. عند العودة من مسار الحجز، تحقق من استعادة الموعد وبقاء التأكيد خطوة صريحة. |
| تكرار الإشعار | لإعادة إرسال الحدث الأصلي استخدم زر Resend في Stripe Dashboard أو `stripe events resend <evt_id> --webhook-endpoint <we_id>` مع نقطة webhook مسجّلة في الـSandbox. استخدم سر توقيع النقطة المسجّلة؛ مستمع CLI المحلي وحده لا يملك معرّف `we_`. افحص أن معرّف الاشتراك والرصيد بقيا كما هما. |

لإعادة الإرسال من Dashboard راجع [دليل Stripe لتسليم الأحداث](https://docs.stripe.com/webhooks#manual-retries). الأوامر التخطيطية تستخدم معرّفات أحداث وجلسات وهمية حتى تستبدلها بمعرّفات Sandbox الفعلية.
| الاشتراكات | الاشتراك المدفوع مسبقًا ينتهي بموعده دون تجديد تلقائي. تحتاج الترقية إلى قاعدة فرق السعر والرصيد، والتخفيض إلى قاعدة اختيار الخطة التالية، والتجديد إلى موافقة وسياسة تحصيل صريحة. |
| الاسترداد | توجد قراءة للأهلية وفق القواعد الحالية. يلزم اعتماد التنفيذ المالي والتسوية والإشعارات والمراجعة. |
| البيانات القديمة | يلزم قرار صريح للحسابات والاشتراكات القديمة وإثبات قابلية الاستبدال. لا اعتماد للآباء ولا نقل ملكية أو تعديل تسويات تلقائيًا. |
| البريد | اختبارات داخلية. يلزم ضبط النقل وهوية المرسل واختبار التسليم. |
| حماية القاصرين والدروس المباشرة | يلزم تحديد كيفية اعتماد صفة ولي الأمر والموافقة، والإشراف على الجلسات، ومسارات التصعيد، وتدريب فريق الدعم وتحديد صلاحياته. |
| الاحتفاظ بالبيانات | سياسات مدة الاحتفاظ بالوثائق والبلاغات وحذفها وأثر الوصول تحتاج موافقة تشغيلية. |
| تقارير التقدّم | يُحفظ التقرير الحالي لكل حجز. قرار الاحتفاظ بسجل مراجعات مستقل ما زال مفتوحًا. |
| النسخ والاستعادة | تحققت استعادة نسخة محلية. يلزم تحديد دورية النسخ والتشفير وصلاحيات الوصول وأهداف الاستعادة واختبارها في بيئة النشر. |
| اللغتان | التنقل والاتجاه وعناصر مشتركة تدعم العربية والإنجليزية. تبقى نصوص قديمة وبعض النماذج وتفاصيل الإشعارات بحاجة إلى استكمال. |
