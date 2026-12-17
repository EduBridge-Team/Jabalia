# تسليم مشروع جباليا — 2026-12-17

> هذا الملف هو نقطة استئناف العمل إذا انتهت المحادثة أو انتقل التنفيذ إلى محادثة جديدة.  
> آخر تحديث: 2026-12-17.  
> لا يحتوي هذا الملف على كلمات مرور أو مفاتيح أو رموز وصول.

## 1. المشروع والمستودع

- المشروع: **Jabalia / EduBridge** — بوابة تشغيلية لمدرسة جباليا.
- المستودع: `EduBridge-Team/Jabalia`.
- حساب GitHub المتصل والمعتمد: `MohammedEmad333`.
- الخادم: Ubuntu على `yalla-server`.
- الموقع العام: https://jabalia.edubridge.win
- قاعدة البيانات: PostgreSQL 17 داخل Docker.
- اتبع بنية Laravel API وReact Web الحالية؛ لا تفترض بنية أخرى.

## 2. حالة الإنتاج — آخر حالة مؤكدة

الإصدار المنشور على API وWeb هو:

`6291e95bece53be86c828e676ed0dd583bf1472f`

وهو دمج PR #12. النشر تم على مرحلتين منفصلتين:
- API: تم نشرها والتحقق من `GIT_SHA=6291e95bece53be86c828e676ed0dd583bf1472f`، وHealth Check ناجح.
- Web: تم نشرها بعد ذلك، والفحص المحلي والعام أعاد HTTP 200.
- PostgreSQL لم يُعَد تشغيله أو استبداله خلال النشر.

صور الإنتاج التي بُنيت:
- API: `sha256:dab7de3e87cc2388030854ac303b6b14da8921269af8bc45ea6dcb9b1d77dbe4`
- Web: `sha256:6771f42d3cea6d71d22b0af5555da12f53d97dfc358a9b02e6c419089dad7c5e`

صور الرجوع السابقة محفوظة بعلامات:
- `edubridge-jabalia-api:pre-consolidation-20261215-204302`
- `edubridge-jabalia-web:pre-consolidation-20261215-204302`

آخر فحص أرسله المشغّل:
- `edubridge-jabalia-api`: healthy
- `edubridge-jabalia-web`: healthy
- `edubridge-jabalia-postgres`: healthy
- الموقع العام: HTTP 200
- API العامة: `{"status":"ok"}`

**لا تفترض أن الإصدار الحالي يتضمن تغييرات PR #13 أو تحديثات Guzzle/Symfony غير المنشورة.** الإصدار الحالي ما زال 6291e95.

## 3. Worktrees والفروع

آخر حالات موثقة على الخادم:

| المسار | الفرع | آخر Commit معروف | الحالة |
|---|---|---|---|
| `/home/ubuntu/Jabalia` | `fix/jabalia-dependency-security` | `88042ca4` | مستودع العمل الأصلي |
| `/home/ubuntu/Jabalia-release` | `release/jabalia-2026-12` | `6291e95` | إصدار الإنتاج |
| `/home/ubuntu/Jabalia-pr13` | `fix/jabalia-institution-verification-alignment` | `f88d187f` | عمل PR #13 |

حالة مهمة في Worktree الخاص بـ PR #13:
- آخر Commit مرفوع إلى GitHub قبل تحديث Guzzle هو `f88d187fb109a18c06086d4be8337a426e35a6a4`.
- ملف `edubridge-api-laravel/composer.lock` تغيّر محلياً بعد ذلك، ولم يكن قد أُنشئ له Commit أو Push بعد آخر نتيجة مؤكدة.
- التحديث المحلي حلّ Guzzle إلى `8.8.1`، ورفع حزم Symfony الأمنية المتأثرة إلى `8.2.2`.
- `composer.json` لم يتغير.
- آخر حالة محلية مؤكدة: الملف الوحيد المعدّل هو `edubridge-api-laravel/composer.lock`.

تحقق من الحالة الفعلية قبل أي كتابة:
```bash
git -C ~/Jabalia-pr13 status --short --branch
git -C ~/Jabalia-pr13 log -1 --oneline
git -C ~/Jabalia-pr13 diff --name-only
```

## 4. PRs وحالة GitHub

### PR #12 — مدمج

- الرابط: https://github.com/EduBridge-Team/Jabalia/pull/12
- Merge Commit: `6291e95bece53be86c828e676ed0dd583bf1472f`
- أضاف دعم ربط حساب مؤسسة موثق وعضويته الإدارية فعالة بتكليف مدير المدرسة.
- تم نشر هذا الإصدار على API وWeb.

### PR #13 — مفتوح وDraft، لم يُدمج

- الرابط: https://github.com/EduBridge-Team/Jabalia/pull/13
- الفرع: `fix/jabalia-institution-verification-alignment`
- الأساس: `feature/jabalia-customization-baseline`
- آخر Head معروف قبل تحديث handoff هذا: `f88d187fb109a18c06086d4be8337a426e35a6a4`.
- لا تدمجه من دون موافقة صريحة جديدة بعد اكتمال CI.

هدف PR #13:
1. حساب `institution` يمكن ربطه كمدير تشغيلي إذا كان بريده موثقاً، والبريد يطابق ملف المدير، ولديه عضوية إدارية فعالة `owner/admin/school_admin` في مؤسسة جباليا النشطة.
2. لا يُشترط لحساب `institution` أن تكون `verification_status` أو `identity_status` بقيمة `verified`. لا تغيّر هذين الحقلين.
3. يبقى حساب `school_director` المخصص خاضعاً لمتطلبات التحقق الفردية الحالية.
4. اختبارات Regression وتحديث ADR 0003.

### نتائج CI على Commit f88d187

- Director isolated Flutter HTTP acceptance: نجاح.
- Academic A12 isolated Flutter HTTP acceptance: نجاح.
- React production build: نجاح.
- Fresh PostgreSQL migration: نجاح.
- Flutter/API contract: نجاح.
- PHP syntax details: نجاح.
- Production API container build: نجاح.
- Dependency security audit: فشل بسبب تنبيه Guzzle جديد على النسخة القديمة `8.7.0`.
- Laravel tests / quality gate: فشلت لأن خطوة Composer audit فشلت.

روابط:
- Composer audit: https://github.com/EduBridge-Team/Jabalia/actions/runs/49952479051
- Web/API quality: https://github.com/EduBridge-Team/Jabalia/actions/runs/49952479069
- Director Flutter acceptance: https://github.com/EduBridge-Team/Jabalia/actions/runs/49952479433
- Academic A12 acceptance: https://github.com/EduBridge-Team/Jabalia/actions/runs/49952479139

تحديث Guzzle المحلي بعد ذلك:
- Guzzle أصبح `8.8.1`.
- Composer validate: ناجح.
- Composer audit: `No security vulnerability advisories found.`
- Symfony packages المتأثرة التي جرى تحديثها تشمل Routing وHTTP Foundation وHTTP Kernel وError Handler وMailer وMime إلى `8.2.2`.
- **هذه النتائج محلية في Worktree ولم يتم إثباتها بعد عبر CI على Commit مرفوع.**

## 5. الخطوة التقنية التالية — بالترتيب

### أ. مزامنة Worktree مع Commit ملف التسليم

ملف التسليم هذا أُضيف مباشرة إلى فرع PR #13 على GitHub، ولذلك قد يكون الفرع البعيد متقدماً على Worktree المحلي. حافظ على تعديل composer.lock أثناء المزامنة:

```bash
cd ~/Jabalia-pr13
git status --short --branch

git stash push -m "preserve-guzzle-lockfile-before-handoff-sync" -- \
  edubridge-api-laravel/composer.lock

git fetch origin fix/jabalia-institution-verification-alignment
git merge --ff-only FETCH_HEAD

git stash pop

git status --short --branch
git diff --check
git diff --name-only
```

إذا فشل stash أو fast-forward أو ظهر تعارض، **توقف ولا تستخدم reset أو clean أو force push**. افحص الحالة أولاً.

المتوقع بعد المزامنة: ملف `composer.lock` وحده معدّل محلياً، وملف handoff موجود في Worktree.

### ب. إعادة التحقق محلياً

استخدم صورة API الموجودة التي توفر PHP 8.4 وComposer 2، مع mount لمجلد API الخاص بـ PR #13 فقط. نفّذ:
- `composer validate --strict`
- `composer show --locked guzzlehttp/guzzle` وتأكد من 8.8.1.
- `composer audit --locked --no-interaction`
- تحقق من Symfony versions المتأثرة.
- `git diff --check` وتأكد أن composer.lock هو ملف الاعتماديات الوحيد المعدّل.

### ج. Commit وPush لتحديث Lockfile

بعد نجاح التحقق:
- Commit مقترح: `fix(security): update Guzzle to 8.8.1`
- Push إلى `fix/jabalia-institution-verification-alignment`.
- لا تستخدم force push.
- انتظر CI جديداً على Head الجديد.
- يجب أن تنجح Composer audit وLaravel tests وبناء API وبقية اختبارات PR.
- بعد نجاح CI، اعرض PR #13 للمراجعة. لا تدمجه قبل موافقة المستخدم الصريحة.

### د. بعد دمج PR #13 بموافقة المستخدم

1. حدّث Worktree `Jabalia-release` فقط بـ fast-forward من فرع feature بعد التحقق من حالة الفرع وPR.
2. أعد بناء API من الإصدار الجديد، ولا تلمس PostgreSQL أو تنفذ migrations دون سبب مثبت.
3. اختبر API الجديدة، ثم انشرها مع rollback موثق.
4. Web لا يحتاج إعادة بناء بسبب PR #13 وحده ما لم تظهر تغييرات Web أخرى.

## 6. النسخة الاحتياطية والرجوع

نسخة ما قبل توحيد المدرسة:
`/home/ubuntu/backups/jabalia-pre-consolidation-20261215-204302`

تحتوي:
- `jabalia-database.dump` — PostgreSQL custom dump، وتم التحقق من إمكانية قراءة قائمة محتوياته عبر pg_restore.
- `admission-documents.tar.gz`
- `teacher-documents.tar.gz`
- `jabalia-compose.yml`
- `metadata.txt`
- `git-status.txt`
- `SHA256SUMS`

كل عناصر SHA256 اجتازت الفحص وقت إنشاء النسخة.

**تنبيه مهم:** أرشيفا المستندات صغيران جداً (105 و112 بايت تقريباً)، وقائمتا محتوياتهما لا تعرضان إلا مدخل الجذر. لا تفترض أنهما يحتويان ملفات مستندات فعلية. النسخة موجودة محلياً تحت home backups؛ لم يتم إثبات وجود نسخة offsite في هذه الخطوة.

لا تحذف مجلد النسخة الاحتياطية أو صور الرجوع قبل إتمام التوحيد واختبارات ما بعد النشر.

## 7. حالة قاعدة بيانات الإنتاج قبل التوحيد

### المدارس

| School ID | الاسم الحالي | Slug | بيانات مهمة |
|---|---|---|---|
| 1 | المدرسة الأولى | `first-school` | نشطة، لها internal_domain، لا يوجد official_email |
| 2 | مدرسة جباليا | slug مولّد | نشطة، لا يوجد internal_domain، لها official_email |

- المدرستان تابعتان للمؤسسة ذات slug `jabalia`.
- على المدرسة 1: 8 طلاب، 12 شعبة، 48 حصة، و7 مواد وفق آخر تقرير أعداد.
- على المدرسة 2: سنة أكاديمية واحدة، فصل واحد، صف واحد، شعبة واحدة، مادة واحدة، ورمز إعداد حساب واحد منتهي الصلاحية.
- على المدرسة 2: لا توجد حصص، ولا تكليفات مدير، ولا ملفات مدير، ولا تسجيلات طلاب أو حضور أو تكليفات معلمين حسب الفحوص السابقة.
- فحوص إضافية أظهرت عدم وجود عمليات نقل معلمين أو طلبات نقل أو حسابات مدرسة أو هويات داخلية أو طلبات تسجيل أو أحداث إدارية أو عمليات ترقية أو حضور موظفين للمدرسة 2.
- توجد 37 علاقة FK مباشرة إلى جدول schools؛ بعضها CASCADE وبعضها RESTRICT. يجب فحص كل القيود التابعة مرة أخرى قبل الحذف. لا تستخدم DELETE CASCADE يدوياً ولا تتجاوز قيود RESTRICT.

### قرارات المستخدم المعتمدة

المستخدم وافق على:
1. جعل المدرسة 1 هي المدرسة الموحدة.
2. تغيير اسم المدرسة 1 إلى `مدرسة جباليا`.
3. نقل البريد الرسمي الموجود في المدرسة 2 إلى المدرسة 1.
4. حذف المدرسة 2 بعد فحص كل التبعيات مع الاحتفاظ ببيانات المدرسة 1.

احتياطات:
- البريد الرسمي في المدرسة 2 كان موثقاً؟ **لا**؛ `official_email_verified_at` كان NULL. انقل قيمة البريد مع إبقاء حالة التوثيق NULL. لا تجعل البريد موثقاً.
- يوجد unique index على `schools.official_email`. في المعاملة، أفرغ قيمة البريد في المدرسة 2 أولاً، ثم ضعها في المدرسة 1، ثم احذف المدرسة 2. نفّذ ذلك داخل transaction واحدة مع assertions وROLLBACK عند أي اختلاف.
- احتفظ بـ slug `first-school` وinternal_domain للمدرسة 1 حالياً لتجنب كسر الروابط والدومين ما لم تثبت مراجعة الكود أن تغييره آمن.
- لا تستخدم cascade يدوياً. دع قيود FK تعمل فقط بعد فحص التبعيات.

### حساب المدير

- الحساب الرسمي المعتمد: User ID 3، الدور `institution`.
- البريد موثق، وعضوية `owner` في مؤسسة Jabalia فعالة.
- `verification_status=pending` و`identity_status=pending` و`session_version=6`.
- لا تغيّر حالة التحقق أو كلمة المرور أو الدور. مسار حساب المؤسسة يستند إلى البريد الموثق والعضوية الإدارية الفعالة؛ PR #13 يصحح التناقض في فحص تعيين المدير.
- المدير السابق: User ID 7، الدور `school_director`، لديه ملف مدير مرتبط وتكليف نشط للمدرسة 1. ملف المدير الحالي ID 1، وسجل الدليل النشط ID 1، بدأ بتاريخ 2026-11-19.
- عند استبداله، أنهِ سجل التكليف التشغيلي وسجل الدليل مع الاحتفاظ بالتاريخ، وأبطل جلسات المدير السابق وفق آلية `SchoolDirectorSession::revoke` أو ما يعادلها بعد مراجعة الكود والـ schema.
- لا تحذف حساب User ID 7 أو ملفه أو سجلاته التاريخية.
- الحساب الآخر User ID 6 لديه عضوية owner فعالة. المستخدم **لم يوافق** على تعطيل هذه العضوية؛ لا تغيّرها.
- لا تغيّر حسابات المعلمين الثلاثة أو حسابات أخرى أثناء عملية التوحيد.

### لا توجد تغييرات بيانات إنتاج حتى الآن

حتى آخر حالة مؤكدة:
- لم يتم تغيير اسم أي مدرسة.
- لم يتم نقل البريد الرسمي.
- لم يتم حذف المدرسة 2.
- لم يتم تغيير تكليف المدير أو عضوية User ID 6.
- لم يتم تشغيل migrations جديدة.
- تغييرات الإنتاج حتى الآن اقتصرت على نشر صور API وWeb عند Commit 6291e95.

## 8. متطلبات التنفيذ الآمن لتوحيد المدرسة

قبل كتابة SQL:
1. راجع schema الفعلي الكامل للجداول: `institution_director_profiles`, `institution_director_assignments`, `school_management_assignments`, `schools`, وقيودها وفهارسها.
2. راجع `SchoolDirectorSession::revoke` ومسارات تعيين المدير في API.
3. أعد فحص كل تبعيات school_id=2 والعلاقات العابرة للصف/الشعبة/المادة/السنة.
4. أعد فحص أعداد المدرسة 1 وحالة العضوية والبريد الرسمي.
5. جهّز transaction واحدة مع `SELECT ... FOR UPDATE` وassertions محددة للمعرفات والحالة المتوقعة.
6. إذا فشل أي شرط، ROLLBACK ولا تحاول إصلاحاً جزئياً.
7. بعد التنفيذ، تحقق من: مدرسة واحدة نشطة باسم مدرسة جباليا، 8 طلاب، 12 شعبة، 48 حصة، البريد الرسمي محفوظ وغير موثق، مدير نشط واحد للحساب 3، سجل المدير السابق محفوظ ومنتهٍ، وعضوية User ID 6 دون تغيير.
8. لا تنفذ العملية حتى يكون PR #13 مدمجاً والإصدار الذي يحتوي إصلاحه منشوراً ومختبراً.

## 9. قواعد لا يجوز تجاوزها

- لا تحذف أو تعدّل بيانات الإنتاج قبل التحقق من نسخة احتياطية حديثة وقابلة للاستعادة.
- لا تستخدم `git reset --hard`, `git clean -fd`, أو force push.
- لا تستخدم `docker compose down` على الإنتاج.
- لا تعِد تشغيل PostgreSQL خلال نشر API أو Web.
- لا تشغّل أوامر طويلة داخل جلسة Termius مباشرة؛ استخدم سكربتات محدودة مع `nohup` وملفات log وPID، وتحقق قبل إعادة التشغيل.
- لا تدّعِ نجاح CI أو النشر إلا بعد فحص النتائج الفعلية.
- لا تدمج PR #13 ولا تحذف المدرسة 2 دون موافقة المستخدم الصريحة بعد عرض نتائج الفحوص.

## 10. رسالة جاهزة لبدء المحادثة التالية

> أكمل مشروع Jabalia من ملف `docs/HANDOFF_JABALIA_2026-12-17.md` في مستودع `EduBridge-Team/Jabalia`. استخدم حساب GitHub المتصل `MohammedEmad333` فقط. ابدأ بفحص الحالة الفعلية للـ PR والفروع والـ worktrees؛ لا تكرر الأعمال المنجزة. الحالة الحرجة: PR #13 مفتوح Draft، وملف composer.lock في Worktree `~/Jabalia-pr13` تم تحديثه محلياً إلى Guzzle 8.8.1 وSymfony 8.2.2، وComposer audit المحلي ناجح، لكن هذا التحديث لم يكن قد رُفع بعد في آخر حالة موثقة. أكمل مزامنته مع Commit ملف التسليم، ثم Commit/Push، وانتظر CI كاملاً. لا تدمج PR #13 دون موافقتي. الإنتاج حالياً على Commit 6291e95 وAPI/Web/PostgreSQL Healthy. النسخة الاحتياطية في المسار الموثق. بعد دمج ونشر إصلاح المدير، أكمل توحيد المدرسة وفق الموافقات والاحتياطات في هذا الملف. لا تغيّر أي بيانات إنتاج قبل مراجعة schema والنسخة الاحتياطية والـ transaction وخطة rollback.
