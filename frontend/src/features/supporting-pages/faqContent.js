import { FEATURES } from '../../config/features'

const accountEligibility = FEATURES.parentExperience
    ? ['يمكن للجميع تصفّح الموقع بالعربية أو الإنجليزية. يبدأ التسجيل المستقل للطالب من عمر 11 عامًا، وتخضع الحجوزات والمدفوعات لقيود حسابات القاصرين وصلاحيات ولي الأمر.',
        'Anyone can browse in Arabic or English. Independent student registration starts at age 11. Booking and payment are subject to minor-account and guardian permissions.']
    : ['يمكن للجميع تصفّح الموقع بالعربية أو الإنجليزية. يبدأ التسجيل المستقل للطالب من عمر 11 عامًا. الحجز والدفع غير متاحَين للطالب المستقل دون 18 عامًا.',
        'Anyone can browse in Arabic or English. Independent student registration starts at age 11. Booking and payment are unavailable to independent students under 18.']

export default [
    {
        id: 'getting-started', label: ['البداية', 'Getting started'], articles: [
            [['ما منصة تجويد وكيف أبدأ؟', 'What is Tajweed and how do I start?'],
                ['تربطك تجويد بمعلّمي القرآن والتجويد في دروس فردية عبر الإنترنت. استكشف المنهج أو اختر معلّمًا ثم راجع الدروس والمواعيد المتاحة.',
                    'Tajweed connects you with Quran and Tajweed teachers for one-to-one online lessons. Explore the curriculum or choose a teacher and check their lessons and availability.'], '/how-it-works'],
            [['من يمكنه استخدام المنصة؟', 'Who can use Tajweed?'],
                accountEligibility],
        ],
    },
    {
        id: 'teachers', label: ['المعلّمون والمنهج', 'Teachers and curriculum'], articles: [
            [['كيف يُعتمد المعلّم وكيف أجد معلّمًا؟', 'How are teachers verified and how do I find one?'],
                ['ترسل حسابات المعلّمين مستندات الاعتماد إلى الإدارة للمراجعة. يمكنك تصفية المعلّمين الظاهرين حسب الدرس أو المستوى ومراجعة عروضهم ومواعيدهم.',
                    'Teachers submit verification documents for administrative review. Filter listed teachers by lesson or level and check their offerings and availability.'], '/find-teachers'],
            [['ما المستويات وهل يقدّم أكثر من معلّم الدرس نفسه؟', 'What are the levels and can I study with different teachers?'],
                ['يتدرّج المنهج من تأسيسي إلى تكميلي ثم متقدم. قد يقدّم أكثر من معلّم الدرس المنهجي نفسه، ويمكنك مقارنة العروض المتاحة.',
                    'The curriculum progresses from Foundation to Intermediate and Advanced. More than one teacher may offer the same curriculum lesson, so you can compare available offerings.'], '/curriculum'],
        ],
    },
    {
        id: 'trial', label: ['الحصة التجريبية', 'Free trial'], articles: [
            [['هل توجد حصة تجريبية مجانية؟', 'Is there a free trial?'],
                ['يمكن للطالب المؤهّل حجز حصة اختيارية مدتها 30 دقيقة لدى معلّم مشارك. تختلف إتاحتها حسب المعلّم والحساب والموعد.',
                    'Eligible students can book an optional 30-minute free trial with a participating teacher. Availability depends on the teacher, account and time slot.'], '/find-teachers?trial=1'],
            [['متى تُستهلك أهلية التجربة؟', 'When is trial eligibility used?'],
                ['تُستهلك الأهلية عند اعتماد إكمال الحصة التجريبية. يمنع وجود تجربة قائمة حجز تجربة أخرى في الوقت نفسه.',
                    'Eligibility is used when completion of the trial is approved. An existing trial booking blocks a second concurrent trial.']],
        ],
    },
    {
        id: 'booking', label: ['الحجز والمواعيد', 'Bookings and scheduling'], articles: [
            [['كيف أحجز درسًا وما المدد المتاحة؟', 'How do I book and how long are lessons?'],
                ['اختر معلّمًا وعرضًا متاحًا لمدة 30 أو 45 أو 60 دقيقة. تتاح المواعيد قبل ساعتين على الأقل وحتى 30 يومًا مقدمًا، ويحتاج الدرس المدفوع اشتراكًا يغطي الموعد ورصيدًا كافيًا.',
                    'Choose a teacher and an available 30-, 45- or 60-minute offering. Book at least two hours ahead and up to 30 days in advance. Paid lessons require sufficient credits and a subscription that covers the appointment.'], '/find-teachers'],
            [['كيف أغيّر الموعد؟', 'How do I reschedule?'],
                ['لتغيير الموعد، افتح الحجز من حجوزاتي واختر موعدًا متاحًا قبل ساعتين على الأقل من بداية الموعد الحالي. يحتاج الموعد الجديد إلى تأكيد المعلّم.',
                    'Open the booking in My Bookings and choose an available time at least two hours before the current start. The teacher must confirm the new time.'], '/student/bookings'],
            [['ماذا يحدث عندما ألغي درسًا؟', 'What happens when I cancel?'],
                ['يمكن إلغاء الحجز المؤهل قبل بدايته. عند إلغاء الطالب درسًا مدفوعًا قبل أقل من ست ساعات من بدايته يُخصم سعر الدرس من الرصيد المحجوز. عند الإلغاء قبل ست ساعات أو أكثر يُحرر الحجز دون هذا الخصم.',
                    'Eligible bookings can be cancelled before they start. If the student cancels a paid lesson less than six hours before it starts, the lesson price is deducted from reserved credits. At six hours or more, the reservation is released without that charge.']],
            [['متى يظهر رابط اللقاء؟', 'When is the meeting link available?'],
                ['إذا أضاف المعلّم رابطًا لحجز مؤكّد، يظهر في تفاصيله ابتداءً من عشر دقائق قبل البداية وحتى انتهاء الموعد. يُفتح اللقاء عبر الرابط الذي يقدّمه المعلّم.',
                    'If the teacher adds a link to a confirmed booking, it appears in the details from ten minutes before the start until the session ends. Join through the link supplied by the teacher.'], '/student/bookings'],
            [['كيف أبلغ عن مشكلة في درس؟', 'How do I report a lesson issue?'],
                ['يمكن لصاحب الحجز المؤهّل فتح اعتراض من تفاصيل الحجز خلال 24 ساعة من تسجيل المعلّم الإكمال، ما دام الحجز بانتظار الاعتماد. لبلاغات السلوك والسلامة، استخدم الإبلاغ المخصص بعد الدخول.',
                    'The eligible booking owner can dispute completion from the booking details within 24 hours of the teacher recording it, while approval is pending. For conduct or safety concerns, use the dedicated report after signing in.'], '/contact'],
        ],
    },
    {
        id: 'credits', label: ['الاشتراكات ورصيد التعلّم', 'Subscriptions and Learning Credits'], articles: [
            [['ما رصيد التعلّم ومتى يُحجز ويُخصم؟', 'What are Learning Credits and when are they reserved or used?'],
                ['يصدر كامل رصيد الخطة عند تفعيل الاشتراك. تعرض الدروس المدفوعة أسعارها برصيد التعلّم. يُحجز السعر عند إنشاء الحجز وتُسوّى الأرصدة وفق نتيجة الحجز وقواعد الإكمال والإلغاء والغياب.',
                    'All plan credits are issued at activation. Paid lessons are priced in Learning Credits. The lesson price is reserved on booking and settled according to the outcome and the completion, cancellation and no-show rules.']],
            [['متى ينتهي الرصيد وهل يمكن ترحيله أو شحنه؟', 'When do credits expire, and can I roll them over or top them up?'],
                ['ينتهي الرصيد مع مدة الاشتراك. لا يُرحّل الرصيد غير المستخدم، ولا تتوفر إضافة رصيد منفصلة.',
                    'Credits expire with the subscription term. Unused credits do not roll over, and separate credit top-ups are unavailable.']],
            [['ما مدد الاشتراك المتاحة؟', 'Which subscription durations are supported?'],
                ['يدعم النظام اشتراكات لمدة شهر أو 3 أو 6 أو 12 شهرًا بحسب الخطط المنشورة. التجديد التلقائي والترقية أو التخفيض الآلي غير متاحة حاليًا.',
                    'Supported terms are 1, 3, 6 and 12 months, depending on the published plans. Automatic renewal and automated upgrades or downgrades are unavailable.'], '/pricing'],
        ],
    },
    {
        id: 'payments', label: ['المدفوعات', 'Payments'], articles: [
            [['أين أجد سجل المدفوعات وكيف أتابع دفعة معلّقة؟', 'Where can I see payment history and check a pending payment?'],
                ['يمكن للطالب المؤهّل فتح سجل المدفوعات وتفاصيل الدفعة من حسابه. تابع حالة الدفعة هناك أو في صفحة نتيجة الدفع بعد العودة من صفحة الدفع المستضافة.',
                    'Eligible students can open Payment History and payment details from their account. Check the status there or on the payment result page when returning from hosted checkout.'], '/student/payment-history'],
            [['كيف يُتحقق من نجاح الدفع؟', 'How are successful payments verified?'],
                ['يعمل تكامل Stripe في الوضع التجريبي. يتحقق الخادم من إشعار الدفع الموقّع قبل تفعيل الاشتراك وإصدار الرصيد. عودة المتصفح إلى صفحة النجاح وحدها لا تغيّر حالة الدفع.',
                    'The Stripe integration operates in test mode. The server checks a signed payment event before activating the subscription or issuing credits. Returning to the success page alone does not change payment status.']],
            [['ما سياسة الاسترداد الحالية؟', 'What is the current refund policy?'],
                ['تُفحص أهلية اشتراك نشط غير مستخدم خلال 48 ساعة من دفعة ناجحة، مع التحقق من الحجوزات والأرصدة المحجوزة وسجل الدفعات. تقديم طلب استرداد ومعالجته غير متاحين حاليًا من الموقع.',
                    'The eligibility check considers an active, unused subscription within 48 hours of a successful payment and checks bookings, reserved credits and payment history. The website does not currently accept or process refund requests.'], '/student/my-subscription'],
        ],
    },
    {
        id: 'progress', label: ['تقدّم التعلّم', 'Learning progress'], articles: [
            [['كيف يُحسب التقدّم وهل حضور الدرس يعني إتقانه؟', 'How is progress measured? Does attendance mean mastery?'],
                ['يعرض التقدّم وقت التعلّم والدروس التي حُضرت وأُقرّ إكمالها. يستند مستوى الإتقان إلى تقييمات المعلّم المسجّلة، ولا يُحتسب بمجرد الحضور.',
                    'Progress shows learning time and attended lessons with approved completion. Mastery comes from recorded teacher assessments rather than attendance alone.'], '/student/my-progress'],
            [['أين أجد ملاحظات المعلّم والتوصيات؟', 'Where can I see teacher feedback and recommendations?'],
                ['تظهر تقارير المعلّم النهائية وملاحظاته وتوصياته، عند توفرها، في تقدّمي التعليمي.',
                    'Finalized reports, feedback and recommendations appear in My Progress when the teacher has recorded them.'], '/student/my-progress'],
        ],
    },
    {
        id: 'account', label: ['الحساب والأمان', 'Account and security'], articles: [
            [['كيف أغيّر كلمة المرور وأدير جلساتي؟', 'How can I change my password or manage sessions?'],
                ['من إعدادات الحساب يمكنك تغيير كلمة المرور وعرض الجلسات النشطة وإنهاء الجلسات الأخرى.',
                    'In Account Settings, you can change your password, view active sessions and sign out of other sessions.'], '/student/settings'],
            [['كيف أعدّل ملفي واللغة والمنطقة الزمنية؟', 'How do I update my profile, language or timezone?'],
                ['عدّل البيانات المتاحة وصورة الحساب من ملفي الشخصي. بدّل لغة الموقع من زر اللغة واضبط المنطقة الزمنية من إعدادات الحساب. تغيير البريد الإلكتروني غير متاح حاليًا.',
                    'Edit supported fields and your picture in My Profile. Switch languages with the website language button and set your timezone in Account Settings. Email changes are currently unavailable.'], '/student/profile'],
        ],
    },
    {
        id: 'notifications', label: ['الإشعارات والتقييمات', 'Notifications and reviews'], articles: [
            [['أين أجد الإشعارات ومتى تُجدول التذكيرات؟', 'Where are notifications and when are reminders scheduled?'],
                ['افتح جرس الإشعارات أو مركز الإشعارات. يُجدول التذكير بالحجز المؤكّد خلال آخر 30 دقيقة قبل الدرس. تشغيل التذكيرات في بيئة الإنتاج لم يُتحقّق منه بعد.',
                    'Open the notification bell or Notifications. Confirmed bookings are scheduled for an in-app reminder in the last 30 minutes before the lesson. Production scheduling has not been verified.'], '/student/notifications'],
            [['متى يمكنني التقييم وهل يشمل ذلك الحصة التجريبية؟', 'When can I review a teacher, including after a trial?'],
                ['يمكن لصاحب الحجز المؤهّل إرسال تقييم واحد بعد اعتماد الإكمال. تسري قاعدة الأهلية نفسها على الحصة التجريبية المكتملة.',
                    'The eligible booking owner can submit one review after approved completion. The same eligibility rule applies to a completed free trial.'], '/student/bookings?category=completed'],
            [['هل أستطيع تعديل تقييمي أو حذفه؟', 'Can I edit or delete a review?'],
                ['يعرض قسم تقييماتي التقييمات المرسلة. تعديل التقييم أو حذفه من حساب الطالب غير متاح حاليًا.',
                    'My Reviews shows your submitted reviews. Student-side editing and deletion are not currently available.'], '/student/reviews'],
        ],
    },
]
