# Jabalia semester timetables

The appointed school director sets up and maintains the timetable in the web portal. School staff supply the dates, subjects, assignments, bell times and lesson slots. The portal does not fill missing slots or choose school data.

## دليل مدير المدرسة

<div dir="rtl" lang="ar">

1. افتح [إعدادات المدرسة](https://jabalia.edubridge.win/institution/settings) وتحقق من السنة والفصل وتواريخه، والصفوف والشعب والمواد. أضف تكليفات المعلمين اللازمة من [إدارة المعلمين](https://jabalia.edubridge.win/institution/teachers).
2. افتح [الجدول المدرسي](https://jabalia.edubridge.win/institution/timetable)، ثم اختر السنة والفصل. تحت **أوقات دوام الفصل**، أدخل بداية كل فترة ونهايتها حسب قرار المدرسة، واضغط **حفظ أوقات هذا الفصل**. راجع إعدادات المدرسة الافتراضية دون تغييرها إذا كان المطلوب تعديل هذا الفصل فقط.
3. راجع التنبيه أدناه قبل إضافة أول حصة إذا كانت المدرسة لا تزال تستخدم جدولاً غير مرتبط بفصل. في **إضافة حصة للجدول** اختر الشعبة والمادة واليوم ورقم الحصة، ثم المعلم المكلّف والغرفة عند الحاجة. الوقت مأخوذ من الإعدادات المحفوظة. بعد الحفظ، راجع التغطية والجدول الأسبوعي والحصص المحفوظة للفصل نفسه. لا يملأ النظام الخانات الناقصة تلقائياً.
4. لتصحيح حصة محفوظة مؤهلة، اختر **تعديل الحصة** ثم **حفظ التعديل**. إذا تغيرت الحصة منذ فتحها، حدّث الجدول ثم أعد فتح التعديل. إذا رُفض التعديل بسبب بديل أو تحضير محفوظ أو تداخل مؤكد، لا تحذف الحصة للتحايل على المنع.

**عند الانتقال من الجدول غير المرتبط بفصل:** لا يوجد زر نشر منفصل. إذا كان الفصل قد بدأ، فقد تظهر حصصه فور حفظ أول حصة بدلاً من الجدول القديم، حتى لو كان جدول الفصل ناقصاً. قبل هذا الحفظ يظهر تأكيد للمدير؛ الإلغاء لا يحفظ الحصة ولا يحذف الجدول القديم. جهّز فصلاً مستقبلياً مسبقاً إذا كان ذلك يناسب تقويم المدرسة، أو نسّق وقت الإدخال مع المدرسة. حفظ أوقات الدوام وحده لا يبدّل الجدول المعروض.

</div>

## Bells, weekdays and weekly limits

- A semester starts with the school's default period times until the director saves its own 1–10 ordered, non-overlapping periods. School weekdays remain shared. Subject limits remain per section and academic year, with lesson usage counted separately per semester. Blank slots are never generated from the limits.
- The appointed director can set periods for an unclosed semester in the current year or in a future academic year. A change cannot move or remove a saved slot for that semester or leave too little capacity for existing subject limits. It does not change a lesson, another semester's saved settings or the school defaults. Closed terms are read-only; past lessons keep their recorded times.

## What is shown and what can be changed

A lesson belongs to a school, academic year, section and, for a semester schedule, an academic term in that year. A year with no terms still accepts year-only entries. Once terms exist, new lessons require an explicit term. Pick non-overlapping term dates in School Settings.

The teacher timetable shows the teacher's own lessons and assigned substitutions. An appointed homeroom teacher also has a read-only schedule for their assigned section. Teacher and student views use the local date in Asia/Hebron; substitutions use the requested class date. The director can inspect earlier terms and unassigned lessons separately. Nothing is copied or moved from the legacy rows. Where a legacy timetable is in use, the first populated semester whose start date has arrived replaces it in dated views. A later semester without applicable lessons shows an empty schedule, not a blend with unassigned lessons. Saving period settings alone does not count as populating a term.

The appointed director can edit the subject, eligible teacher, weekday, period or room of a saved lesson in an unclosed semester of the current academic year. The lesson ID, school, year, semester and section stay fixed. Legacy or closed-term lessons cannot be edited this way. A linked substitution, saved preparation or confirmed shared lesson prevents a change; do not delete a lesson to work around these checks. Ordinary edits have no separate change log. The existing overlap confirmation record is separate.

## Director confirmation for a shared teaching slot

When adding a lesson to a saved semester timetable, an active institution director appointed to that school can confirm a teacher overlap for exactly two sections in the same Jabalia school, term, day and period, with the same start and end times. Both section/subject assignments must be active. The first Save does not add a lesson: the warning shows the teacher, both classes, and the day and period. Cancel leaves the timetable unchanged. Confirm applies only to that lesson and that conflict, and records the director and the two lesson IDs. If the warning expires or the timetable changes, review the slot and save again. The director timetable marks both entries while the pair still exists.

This does not allow same-room or same-section collisions, partial time overlaps, three simultaneous sections, cross-school overlaps, or overrides on unassigned legacy rows. The Edit action cannot create a confirmed overlap or change one side of an existing one. Back up the overlap confirmation records before any rollback that would drop their table.

## API and support notes

The timetable API's default Jabalia list returns the effective timetable. Authorized managers can request `include_history=1` to read separate saved and unassigned schedules; group or filter by year and term before displaying a weekly grid. `academic_term_id` is required for Jabalia timetable POSTs when the requested year has terms. Use the current web director controls for semester writes. Do not roll back the semester or bell-period migrations while term-scoped lessons or term settings exist; their rollback guards protect those records.
