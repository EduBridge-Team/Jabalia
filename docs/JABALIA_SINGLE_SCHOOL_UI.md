# Jabalia single-school screens

The director still chooses real academic options: grade, year, term, subject and teacher as relevant. When there is only one eligible active school, pages use its existing ID and show its name as text. When a grade has only one section in the relevant academic year, class options show the grade and still submit that section's existing ID. Where multiple sections share a grade and year, their names distinguish them. No IDs, grades, years, terms or sections are hard-coded.

The director's **إعدادات المدرسة** page now contains the existing academic setup forms for years, terms, grades, subjects and sections. The **الصفوف والشعب والمواد** page still opens at the same address and shows the academic overview. The legacy multi-school administration page and Add School stay hidden in Jabalia. Teacher and parent roles do not gain access to settings.

Timetable links still honor an eligible school and section, including a section from a different academic year. A link to an unavailable school shows an error rather than picking another school. Teacher transfer needs another eligible school and a specific destination; student transfer and promotion still require a destination choice. Other tenant UI, API permissions, payload IDs and stored data are not changed by this web-only update.
