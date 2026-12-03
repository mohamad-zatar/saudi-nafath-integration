<div dir="rtl">

# تكامل نفاذ (Saudi Nafath Integration)

حزمة PHP مفتوحة المصدر مع جسر لإطار Laravel، للتحقق من الهوية عبر **نفاذ**. تقدّم واجهة برمجية واحدة تعمل مع TCC وazakaw ومسار Elm، وتتحقق من توقيع الإشعارات الواردة (Callbacks) تلقائياً.

<p><a href="README.md">English</a> · <a href="docs/README.md">التوثيق (بالإنجليزية)</a></p>

> [!NOTE]
> هذا مشروع مستقل مفتوح المصدر، وليس تابعاً لمركز المعلومات الوطني ولا لسدايا ولا لشركة علم ولا لـ TCC ولا لـ azakaw ولا لأي مزوّد آخر، ولا يحظى بدعمهم أو اعتمادهم. «نفاذ» علامة تجارية مملوكة لأصحابها. تحتاج إلى اتفاقية وبيانات اعتماد خاصة بك مع أحد المزوّدين؛ راجع [الحصول على بيانات الاعتماد](docs/getting-credentials.md).

## لماذا هذه الحزمة؟

لا توجد واجهة برمجية عامة واحدة لنفاذ. تصل الجهات إلى نفاذ عبر مسار Elm أو عبر أحد المجمّعين (Aggregators)، ويختلف كل مزوّد في الروابط ورموز الأخطاء ومسميات الحالات، والأهم: في طريقة التحقق من الإشعارات الواردة. وأي خطأ في هذا الجزء يتيح لأي شخص يصل إلى رابط الإشعار أن يزوّر عملية تحقق ناجحة.

توفّر الحزمة:

- **واجهة واحدة لعدة مزوّدين:** `tcc` و`azakaw` و`elm`، إضافة إلى `fake` للاختبارات. تغيير المزوّد يتم من الإعدادات فقط.
- **إشعارات لا يمكن تزويرها:** يحدد كل مزوّد عوامل التحقق الإلزامية. في TCC يلزم مفتاح الواجهة المُعاد **و**توقيع RS256 صالح، مع مطابقة الشخص والخدمة والعملية. يمكن للإعدادات إضافة تحقق جديد لكنها لا تستطيع إلغاء تحقق إلزامي، ولا يوجد خيار لتعطيل التحقق.
- **انتهاء صلاحية صحيح:** بعض المزوّدين مثل TCC لا يرسلون شيئاً عند انتهاء المهلة، لذا تحسب الحزمة موعد انتهاء من نافذة كل خدمة وتنهي العمليات بنفسها.
- **أخطاء مصنّفة:** رموز مثل «توجد عملية نشطة» أو «طلبات كثيرة» تتحول إلى `ProviderException` واضح، حتى لو وصلت مع رمز HTTP 200.
- **تخزين يراعي نظام حماية البيانات الشخصية:** يُخزَّن رقم الهوية كقيمة مُجزّأة بمفتاح (HMAC)، ولا يُحفظ الرقم نفسه إلا مشفّراً وعند الحاجة فقط، ولا تُحفظ بيانات الهوية إطلاقاً.
- **نواة مستقلة عن الأطر:** تعتمد على واجهات PSR فقط، ويضيف جسر Laravel الواجهة الساكنة (Facade) والترحيل ومسار الإشعارات والأحداث والمهام المجدولة وأوامر Artisan.

## المزوّدون المدعومون

| المشغّل | الحالة | مصدر النتيجة | التحقق من الإشعار |
|---|---|---|---|
| `tcc` | مستقر | إشعار موقّع | مفتاح الواجهة + توقيع RS256 + المطابقة |
| `azakaw` | مستقر | إشعار مع تأكيد بالاستعلام | مفتاح الإشعار، وتُقرأ النتيجة من الواجهة |
| `elm` | تجريبي | إشعار مع تأكيد بالاستعلام | تُقرأ النتيجة من الواجهة |
| `fake` | للاختبارات | نتيجة مبرمجة | لا يعمل في بيئة الإنتاج |

## المتطلبات

- PHP 8.2 أو أحدث
- Laravel 12 أو 13 (للجسر فقط)
- اتفاقية مزوّد خدمة نفاذ وبيانات اعتماد من أحد المزوّدين
- عنوان IP صادر مُدرج في قائمة السماح لدى المزوّد، وغالباً يلزم أن يكون الخادم داخل المملكة

## التثبيت

<div dir="ltr">

```bash
composer require mohamad-zatar/saudi-nafath-integration
php artisan vendor:publish --tag=nafath-config
php artisan vendor:publish --tag=nafath-migrations
php artisan migrate
```

</div>

## بداية سريعة (Laravel مع TCC)

**١. الإعدادات** في ملف `.env`:

<div dir="ltr">

```dotenv
NAFATH_DRIVER=tcc
NAFATH_TCC_ENV=preproduction
NAFATH_TCC_API_KEY=your-outbound-api-key
NAFATH_TCC_CALLBACK_API_KEY=the-key-tcc-echoes-in-callbacks
NAFATH_TCC_PUBLIC_KEY_PATH=/secure/path/tcc-callback-public.pem
NAFATH_TCC_JWT_ISSUER=issuer-value-from-your-provider
NAFATH_TCC_JWT_AUDIENCE=audience-value-from-your-provider
NAFATH_ROUTES_ENABLED=true
NAFATH_HASH_KEY=a-long-random-secret
```

</div>

سجّل الرابط `https://your-domain.example/nafath/callback/tcc` لدى TCC، ثم افحص الإعدادات بالأمر `php artisan nafath:doctor`.

**٢. بدء عملية التحقق** وعرض الرقم للمستخدم ليختاره في تطبيق نفاذ:

<div dir="ltr">

```php
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Laravel\Facades\Nafath;

$tx = Nafath::start(
    new NafathRequest($request->input('national_id'), 'Login', $request->ip()),
    subjectType: $user->getMorphClass(),
    subjectId: $user->getKey(),
);

// $tx->random: الرقم الذي يختاره المستخدم في تطبيق نفاذ
// $tx->expiresAt: موعد الانتهاء المحسوب على الخادم
```

</div>

**٣. الاستجابة للنتيجة:** يتحقق مسار الإشعارات من الإشعار ثم يطلق حدثاً واحداً فقط:

<div dir="ltr">

```php
use Illuminate\Support\Facades\Event;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;

Event::listen(function (NafathVerificationCompleted $event) {
    $event->transaction->subject->markIdentityVerified();
});
```

</div>

**٤. تشغيل المُجدوِل** لإنهاء الطلبات التي لم يُرد عليها كل دقيقة وحذف السجلات القديمة يومياً: `php artisan schedule:work`.

## التوثيق

التوثيق الكامل متاح باللغة الإنجليزية في مجلد [docs](docs/README.md)، ويشمل: البدء، والحصول على بيانات الاعتماد، والمفاهيم، والإعدادات، وأمان الإشعارات، والأخطاء، وحماية البيانات، والاختبار، وإضافة مزوّدين جدد، وحل المشكلات، ووصفات جاهزة مثل «تسجيل الدخول عبر نفاذ».

## المساهمة والأمان والترخيص

- المساهمات مرحّب بها، خاصة إضافة مزوّدين جدد. اقرأ [CONTRIBUTING.md](CONTRIBUTING.md).
- أبلغ عن الثغرات الأمنية بشكل خاص كما في [SECURITY.md](SECURITY.md).
- مرخّص بموجب [رخصة MIT](LICENSE).

</div>
