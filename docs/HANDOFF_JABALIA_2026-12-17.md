# تسليم مشروع جباليا — 2026-12-17

> **سجل تاريخي.** نقطة الاستئناف الحالية هي [HANDOFF_JABALIA_2026-12-22.md](HANDOFF_JABALIA_2026-12-22.md). حالة الإنتاج والمدارس والمجلدات الموصوفة هنا قديمة.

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
| `/home/ubuntu/Jabalia-pr13` | `fix/jabalia-institution-verification-alignment` | محلياً `33f248fb`؛ البعيد `d3f47b4d` وقت آخر تحقق | عمل PR #13؛ نفّذ fast-forward محلياً قبل أي commit جديد |

حالة مهمة في Worktree الخاص بـ PR #13:
- Commit الاعتماديات المرفوع إلى GitHub: `33f248fb29c880a6c6cd948fdca728f1c079e750`.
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

### PR #13 — مدمج بنجاح

- الرابط: https://github.com/EduBridge-Team/Jabalia/pull/13
- الفرع: `fix/jabalia-institution-verification-alignment`
- الأساس: `feature/jabalia-customization-baseline`
- PR #13: https://github.com/EduBridge-Team/Jabalia/pull/13
- Merge Commit: `39981b09e753251b38e0dacf6f6e2cc0ac436060`.
- تم الدمج بطريقة Squash في `feature/jabalia-customization-baseline` بعد موافقة المستخدم.
- PR head الذي اجتاز الفحوص: `9a95a90f7b35f35639b4d5bd332c7f6b1011b221`.
- Worktree المحلي `~/Jabalia-pr13` كان عند `33f248fb` عند آخر فحص؛ لا تستخدمه كمرجع نشر. اعتمد فرع feature المدمج وتحقق من آخر حالة GitHub قبل التحديث.

هدف PR #13:
1. حساب `institution` يمكن ربطه كمدير تشغيلي إذا كان بريده موثقاً، والبريد يطابق ملف المدير، ولديه عضوية إدارية فعالة `owner/admin/school_admin` في مؤسسة جباليا النشطة.
2. لا يُشترط لحساب `institution` أن تكون `verification_status` أو `identity_status` بقيمة `verified`. لا تغيّر هذين الحقلين.
3. يبقى حساب `school_director` المخصص خاضعاً لمتطلبات التحقق الفردية الحالية.
4. اختبارات Regression وتحديث ADR 0003.

### نتائج CI على Commit f88d187 (تاريخية)

- Director وAcademic Flutter acceptance: نجاح.
- React production build وFresh PostgreSQL migration وFlutter/API contract وPHP syntax وProduction API container: نجاح.
- Composer audit فشل وقتها بسبب تنبيه Guzzle على النسخة القديمة `8.7.0`، ثم عولج في التحديث التالي.

### تحديث الاعتماديات على Commit 33f248fb

- Guzzle: `8.8.1`.
- Symfony packages الأمنية المتأثرة، ومنها Routing وHTTP Foundation وHTTP Kernel وError Handler وMailer وMime: `8.2.2`.
- `composer.json` لم يتغير؛ التحديث كان في `composer.lock` فقط.
- Composer validate: ناجح.
- Composer audit محلياً: `No security vulnerability advisories found.`.
- Commit مرفوع: `33f248fb29c880a6c6cd948fdca728f1c079e750`.

### نتائج GitHub Actions على Commit 33f248fb

جميع الـ 4 workflows انتهت بنجاح:
- Dependency security audit: success — https://github.com/EduBridge-Team/Jabalia/actions/runs/50127975088
- Web and API quality checks: success — https://github.com/EduBridge-Team/Jabalia/actions/runs/50127974906
- Director isolated Flutter HTTP acceptance: success — https://github.com/EduBridge-Team/Jabalia/actions/runs/50127975289
- Academic A12 isolated Flutter HTTP acceptance: success — https://github.com/EduBridge-Team/Jabalia/actions/runs/50127975003

### نتائج GitHub Actions على PR head `9a95a90f7b35f35639b4d5bd332c7f6b1011b221`

جميع الـ 4 workflows انتهت بنجاح:
- Director isolated Flutter HTTP acceptance: success — https://github.com/EduBridge-Team/Jabalia/actions/runs/50132992884
- Dependency security audit: success — https://github.com/EduBridge-Team/Jabalia/actions/runs/50132992874
- Academic A12 isolated Flutter HTTP acceptance: success — https://github.com/EduBridge-Team/Jabalia/actions/runs/50132993068
- Web and API quality checks: success — https://github.com/EduBridge-Team/Jabalia/actions/runs/50132992902

تم دمج PR #13 بعد نجاح هذه الفحوص وموافقة المستخدم. Merge Commit: `39981b09e753251b38e0dacf6f6e2cc0ac436060`.

## 5. الخطوة التقنية التالية — بالترتيب

### أ. تحديث Release Worktree بعد دمج PR #13

الإنتاج ما زال على Commit `6291e95`. يجب تحديث Worktree الإصدار فقط بـ fast-forward من فرع feature بعد التحقق من أن الفرع البعيد يحتوي Merge Commit `39981b09` وأن Release Worktree نظيف:

```bash
cd ~/Jabalia-release
git status --short --branch
git fetch origin feature/jabalia-customization-baseline
git merge --ff-only FETCH_HEAD
git log -1 --oneline
git status --short --branch
```

إذا ظهر أي تعديل محلي أو فشل fast-forward، توقف ولا تستخدم reset أو clean أو force push.

### ب. نشر إصلاح API

- راجع Docker Compose وDockerfile والاعتماديات قبل البناء.
- ابنِ API فقط من Merge Commit الجديد؛ لا تحتاج Web إلى إعادة بناء بسبب PR #13 وحده.
- تحقق من صور الرجوع، النسخة الاحتياطية، Health Check، وقيمة `GIT_SHA` قبل وبعد النشر.
- لا تشغّل migrations أو تعِد تشغيل PostgreSQL؛ PR #13 لا يضيف migrations.
- استخدم rollback موثق إذا فشل API health check.

### ج. بعد نشر API والتحقق منها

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

> أكمل مشروع Jabalia من ملف `docs/HANDOFF_JABALIA_2026-12-17.md` في مستودع `EduBridge-Team/Jabalia`. استخدم حساب GitHub المتصل `MohammedEmad333` فقط. ابدأ بفحص الحالة الفعلية للـ PR والفروع والـ worktrees؛ لا تكرر الأعمال المنجزة. الحالة الحالية: PR #13 تم دمجه بنجاح بطريقة Squash في `feature/jabalia-customization-baseline` بموجب موافقتي. Merge Commit هو `39981b09e753251b38e0dacf6f6e2cc0ac436060`. جميع 4 workflows نجحت على PR head `9a95a90f7b35f35639b4d5bd332c7f6b1011b221`، بما فيها Composer/npm audit وLaravel tests وAPI build وFlutter acceptance. Guzzle 8.8.1 وSymfony 8.2.2. الإنتاج ما زال على Commit `6291e95`، ولم يُنشر إصلاح PR #13 بعد ولم تتغير قاعدة البيانات. ابدأ بفحص الحالة الفعلية لـ GitHub وWorktrees، ثم حدّث `~/Jabalia-release` بـ fast-forward فقط إلى فرع feature، وابنِ وانشر API فقط مع rollback. بعد نجاح API، أكمل توحيد المدرسة وفق الموافقات والاحتياطات في هذا الملف. لا تعدّل قاعدة الإنتاج قبل إعادة الفحص والنسخة الاحتياطية وخطة transaction/rollback. الإنتاج حالياً على Commit 6291e95 وAPI/Web/PostgreSQL Healthy. النسخة الاحتياطية في المسار الموثق. بعد دمج ونشر إصلاح المدير، أكمل توحيد المدرسة وفق الموافقات والاحتياطات في هذا الملف. لا تغيّر أي بيانات إنتاج قبل مراجعة schema والنسخة الاحتياطية والـ transaction وخطة rollback.
