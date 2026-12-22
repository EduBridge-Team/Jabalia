# تسليم مشروع جباليا — 2026-12-22

> نقطة الاستئناف الحالية. يحل محل [HANDOFF_JABALIA_2026-12-17.md](HANDOFF_JABALIA_2026-12-17.md) الذي يبقى سجلاً تاريخياً.
> آخر تحقق من الخادم: 2026-12-23 بعد تفعيل الملاحظات الصحية.
> لا يحتوي هذا الملف على كلمات مرور أو مفاتيح أو رموز وصول.

## 1. المشروع والخادم

- المستودع: `EduBridge-Team/Jabalia`. فرع التكامل والإنتاج الوحيد هو `main` (انظر [BRANCHING.md](../BRANCHING.md)).
- الخادم: `yalla-server` (Ubuntu). لا يوجد وصول SSH آلي؛ تُنفَّذ الأوامر يدوياً وتُلصق النتائج.
- الموقع: https://jabalia.edubridge.win — API على `127.0.0.1:8091` والويب على `127.0.0.1:8092` خلف Caddy.
- مجلد النشر: `/home/ubuntu/Jabalia-release`، على الفرع المحلي `main` الذي يتتبع `origin/main`. ملف البيئة `edubridge-api-laravel/.env.jabalia` داخل هذا المجلد (غير متتبَّع في Git).

## 2. حالة الإنتاج المؤكدة

| البند | القيمة |
|---|---|
| إصدار API والويب | `e6d3da46c87bc369e9bcf46be4cbcec9e860b427` (PR #46) |
| الحاويات | `edubridge-jabalia-api` و`edubridge-jabalia-web` سليمتان؛ `edubridge-jabalia-postgres` لم يُعد تشغيلها أثناء النشر |
| الترحيلات | آخرها `2026_12_22_000000_create_jabalia_health_notes` (الدفعة 27). نشر #46 لم يضف ترحيلات |
| المدارس | مدرسة واحدة فعالة (المعرّف 1): `مدرسة جباليا المشتركة لتعليم الصم`. التوحيد المذكور في تسليم 2026-12-17 منجز |
| الجدول | 48 حصة محفوظة |
| الملاحظات الصحية | **مفعّلة** منذ 2026-12-23 (`JABALIA_HEALTH_NOTES_ENABLED=true` في `.env.jabalia`). تظهر في قائمة المدير فقط، والطلب دون تسجيل دخول يُرفض بـ 401. اختبار الاستعادة الوهمي نجح 27/27 على الخادم، وتحقق المالك منها بعد التفعيل |

## 3. النسخ الاحتياطية

- **النسخة اليومية** (`jabalia-backup.timer`، 04:00 UTC): السكربت `/usr/local/bin/jabalia-backup.sh` يستثني الآن بيانات `jabalia_health_notes` و`jabalia_health_note_attachments` ويرفض أي نسخة تحتويها. النسخة الأصلية من السكربت محفوظة في `/usr/local/bin/jabalia-backup.sh.bak-20261222`. الملفات في `/home/ubuntu/jabalia-backups`، ويسحبها جهاز النسخ الاحتياطي.
- **نسخة الملاحظات الصحية** (`jabalia-health-notes-backup.timer`، 04:15 UTC): `/usr/local/bin/jabalia-health-notes-backup.sh backup` إلى `/home/ubuntu/jabalia-health-note-backups` (صلاحيات 700). تُحذف الأرشيفات بعد 30 يوماً من التقاطها. **لا تضف هذا المجلد ولا وحدة التخزين `edubridge-jabalia_edubridge-jabalia-health-notes` إلى أي سحب أو نسخ خارجي.** فحص `preflight` على نسخة ما قبل النشر نجح.
- التفاصيل: [JABALIA_HEALTH_NOTES.md](JABALIA_HEALTH_NOTES.md).

## 4. طريقة النشر المعتمدة

```bash
cd ~/Jabalia-release
git status --short                         # يجب أن يكون فارغاً
git fetch origin
git merge --ff-only origin/main
git log -1 --oneline
stamp=$(date -u +%Y%m%dT%H%M%SZ)
docker tag edubridge-jabalia-api:latest edubridge-jabalia-api:pre-prNN-$stamp
docker tag edubridge-jabalia-web:latest edubridge-jabalia-web:pre-prNN-$stamp
export EDUBRIDGE_BACKUP_DIR=/home/ubuntu/jabalia-backups/jabalia-prNN-$stamp
nohup bash deploy/schools-update.sh jabalia > ~/jabalia-deploy-prNN-$stamp.log 2>&1 &
tail -f ~/jabalia-deploy-prNN-$stamp.log
```

السكربت يأخذ نسخة احتياطية ويتحقق منها، يبني الصور والموقع يعمل، يطبق الترحيلات بالصورة الجديدة، يستبدل الحاويات دون لمس PostgreSQL، ثم يتحقق من الصحة ومن `GIT_SHA`.

**التراجع** (عندما تكون الترحيلات إضافية فقط):

```bash
docker tag edubridge-jabalia-api:pre-prNN-$stamp edubridge-jabalia-api:latest
docker tag edubridge-jabalia-web:pre-prNN-$stamp edubridge-jabalia-web:latest
GIT_SHA=<الإصدار السابق> docker compose --project-name edubridge-jabalia \
  --env-file edubridge-api-laravel/.env.jabalia -f deploy/jabalia-compose.yml up -d --no-deps api web
```

نقطة التراجع الحالية: الصور `pre-health-$(cat ~/jabalia-health-on.stamp)` (الإصدار `b2d81660` والميزة معطلة)، والنسخة في `/home/ubuntu/jabalia-backups/jabalia-health-on-<stamp>/`، ونسخة ملف البيئة قبل التفعيل في `~/.env.jabalia.pre-health-<stamp>` (صلاحيات 600). نقطة أقدم: `pre-pr44-20261222T010804Z` (`8d880641`).

**إيقاف الملاحظات الصحية:** غيّر السطر أولاً إلى `JABALIA_HEALTH_NOTES_ENABLED=false` في `.env.jabalia` (الـ API يقرأه عند التشغيل، فإعادة وسم الصور وحدها لا توقف الميزة). ثم إما أعد النشر بالطريقة أعلاه، أو للتراجع السريع أعد وسم صور `pre-health-*` كـ `latest` وشغّل أمر التراجع أعلاه بـ `GIT_SHA=b2d816607d0c5e6bd0eb2630c3d49e4724f464fe`. الملاحظات المحفوظة تبقى في قاعدة البيانات وفي نسخها الاحتياطية.

**تنبيه:** كان `origin/main` في هذا المجلد قديماً (عند `372ab1ec`) لأن إعداد الجلب كان يقتصر على فرع feature. أُضيف `+refs/heads/main:refs/remotes/origin/main` إلى `remote.origin.fetch`. لا تستخدم `git switch` مع إخفاء الأخطاء؛ تحقق من `git rev-parse origin/main` قبل أي انتقال.

## 5. المهام المفتوحة

1. **متابعة نسخ الملاحظات الصحية**: بعد كل تشغيل للمؤقت (04:15 UTC) يجب أن ينتهي `journalctl -u jabalia-health-notes-backup.service -n 5 --no-pager` بسطر `Verified health archive`. قبل أي نشر يغيّر الملاحظات الصحية، شغّل `bash deploy/jabalia-health-notes-drill.sh run` من `~/Jabalia-release`؛ يعمل ببيانات وهمية في حاويات معزولة ولا يلمس الإنتاج.
2. **#18**: تنتظر إدخال المدرسة لجدولها بأدوات المدير. القرارات مسجلة في التذكرة.
3. **#22**: أُغلقت في 2026-12-23 بعد التفعيل. التذكرة المفتوحة الوحيدة هي #18.
4. **تنظيف اختياري**: القرص ممتلئ بنسبة 80٪، وذاكرة البناء في Docker حوالي 19 GB قابلة للاسترداد (`docker builder prune`). المجلدان `~/Jabalia` (فرع `fix/jabalia-dependency-security`) و`~/Jabalia-pr13` قديمان؛ لا تستخدمهما للنشر.

## 6. قواعد لا يجوز تجاوزها

- لا تعدّل أو تحذف بيانات الإنتاج قبل نسخة احتياطية حديثة ومتحقق منها.
- لا `git reset --hard` ولا `git clean -fd` ولا force push.
- لا `docker compose down` على الإنتاج، ولا إعادة تشغيل PostgreSQL أثناء نشر API أو الويب.
- شغّل الأوامر الطويلة عبر `nohup` مع ملف سجل.
- لا تدّعِ نجاح CI أو النشر قبل فحص النتائج الفعلية.
- لا تُدرج بيانات طلاب حقيقية في الاختبارات أو التذاكر أو السجلات.

## 7. رسالة جاهزة لبدء المحادثة التالية

> أكمل مشروع Jabalia من ملف `docs/HANDOFF_JABALIA_2026-12-22.md` في `EduBridge-Team/Jabalia`. الإنتاج على `e6d3da46` وسليم، والملاحظات الصحية مفعّلة للمدير فقط. ابدأ بفحص الحالة الفعلية لـ GitHub والخادم دون تكرار العمل المنجز، ولا تغيّر بيانات الإنتاج دون نسخة احتياطية وموافقتي.
