# AI article style (standing prompt)

The owner's standing rules for every article the AI post maker (Admin → AI Content,
`ai:generate-posts`) writes. The prompt text itself lives in
`GenerateAiPost::writerRules()`; change it there, and keep this page in step.

## Language
- Nepali first. New topics default to Nepali only, and topics once set to "both" were
  switched to Nepali (migration `2027_02_10_000000`). English only when a topic is set to English.
- Simple, professional Nepali in Devanagari. English words only in brackets where needed.
- Official codes (E-9, EPS, Gov24) stay in Latin letters. Korean office, form and place
  names are written in Hangul with the Nepali meaning in brackets, e.g. 외국인등록증 (विदेशी दर्ता कार्ड).
- The post page shows the body in `font-nepali` (Noto Sans Devanagari + Noto Sans KR).

## Structure
1. Title (SHIRSHAK / TITLE).
2. Summary (SARAMSH / EXCERPT): a 2-3 sentence Nepali gist; also fills the SEO description.
3. Body (LEKH / BODY):
   - introduction paragraph;
   - 3-5 sections, each starting with `खण्ड: [heading]` / `Section: [heading]` (saved as headings);
   - `निष्कर्ष:` / `Conclusion:` (saved as a heading);
   - `थप जानकारी:` / `More information:` with official sites or helplines (saved as a heading).
4. FAQ (PRASHNA_UTTAR / FAQ): 3-5 real reader questions; fills the FAQ box.
5. TAGS: 3-5 short tags, including नेपालीइनकोरिया.

## Boxes filled automatically
- SEO title and description: from the title and summary.
- FAQ box: from the FAQ block.
- Sources box: the RSS items used, plus any official site the article names
  (HiKorea, Gov24, EPS, Ministry of Employment and Labor, Immigration Service, Easy Law, K-Pass).
  Links are never taken from the AI's own text.
- Tags: existing tags are reused, missing ones created.
- Section: the topic's section; else the Topics word and hashtag rules; else a section
  named after the topic (an existing one if it matches, or a new one).

## Never
- Raw HTML (`<br>`, `<div>`, `<p>`), HTML entities (`&nbsp;`) or Markdown (`**`, `##`).
  The parser strips them anyway, and the post page renders old paragraphs that still hold tags.
- Invented numbers, dates, fees or laws.

Drafts only: an admin publishes each post.
