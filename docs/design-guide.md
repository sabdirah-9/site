# Design & build guide for the Masjid At-Taqwa site

Sources: m3.material.io (rendered 2026-12-05), Google Design's M3 Expressive research article, web.dev and WCAG. Links are at the end.

---

## 1. What M3 Expressive is (and isn't)

- It is an evolution of Material 3, not "M4". It adds new components, a spring-based motion system, emphasized type styles, a 35-shape library and richer color.
- It is Google's most researched update since 2014: **46 studies and 18,000+ participants**.
  - People spotted key UI elements **up to 4× faster** in expressive designs.
  - Users of every age preferred it, rising to **87%** among 18–24-year-olds.
  - It **erased age differences**: users 45+ found elements as quickly as younger users. This matters for a congregation with many older members.
- **Cautions from the same research:**
  - "No amount of expressive design will beat basic functionality."
  - Removing text labels hurt usability.
  - Breaking familiar patterns hurt usability.
  - A strong minority of people prefer calmer designs.
  - Context matters: an expressive style suits a media app, not a bank.
  - **For a masjid:** keep the tone dignified, make one or two moments expressive, and keep the rest calm.

## 2. The seven expressive tactics, applied to this site

| Tactic | What M3 says | Masjid site application |
|---|---|---|
| 1. Variety of shapes | Mix round and square shapes for contrast, and break from the surrounding shape to draw attention. | Use a fully rounded (pill) **Donate** button among squarer cards. An arch shape could crop the hero photo. |
| 2. Rich, nuanced color | Use primary, secondary and tertiary contrast to rank actions. Without contrast, elements blend together. | Green = primary surfaces. Gold = **reserved for the main actions** (Donate, Pledge). Don't spend gold on decoration. |
| 3. Typography for emphasis | Use emphasized (heavier) styles for headlines, actions and selected states, for editorial moments. | Show the fundraising figures as Display Large emphasized. Keep body text plain. |
| 4. Containment | Group like content. Give the most important item the brightest surface and the most space. | Prayer times, the campaign progress and "ways to give" each sit in their own clear container. |
| 5. Fluid motion | Spring physics, either the *expressive* scheme (with bounce) or the *standard* one (minimal bounce). | Use **standard** springs for most of the site. One bounce on the progress bar filling in, and nothing else. Respect `prefers-reduced-motion`. |
| 6. Component flexibility | Adapt controls to context and screen size. | Show a sticky "Donate" bar on mobile and a header button on desktop. |
| 7. Hero moments | "Stick to one or two." Combine tactics on the most important interaction. | **Hero moment = the campaign progress block on the homepage.** A second one could be the donation confirmation. |

**The email Send case study is the model for Donate.** Google moved Send from a small toolbar icon to a large, colored button near where the user's attention already is, and people found it **4× faster**. Treat Donate the same way: a large, labeled button in a colored container, placed where the eye already is.

## 3. M3 numbers worth adopting

**Breakpoints** (web uses px wherever M3 says dp)

| Name | Width | Layout |
|---|---|---|
| Compact | < 600 | 1 column, bottom/sticky actions |
| Medium | 600–839 | 1 column (2 only for low-density content) |
| Expanded | 840–1199 | 2 columns recommended |
| Large | 1200–1599 | 2 columns |
| Extra-large | 1600+ | up to 3 columns |

**Corner radius scale:**
- None 0
- Extra small 4
- Small 8
- Medium 12
- Large 16
- Large increased 20
- Extra large 28
- Extra large increased 32
- Extra extra large 48
- Full (pill)

Two rules for using it:
- Buttons default to **Full**.
- Avoid large corners on dense cards.
- **When nesting rounded shapes:** inner radius = outer radius − padding. For example, 48 − 14 = 34.

**Elevation:**
- There are six levels (0 to +5). Elements at rest sit on 0 to +3. Levels +4 and +5 are only for hover and drag.
- M3 separates surfaces by **tone first and shadow second**: "less is more".
- Use a visible shadow only to protect elements on a busy or patterned background. The site's green geometric pattern is exactly that case.

**Type:**
- There are 15 baseline styles and 15 emphasized styles (Display, Headline, Title, Body, Label, each in Large, Medium and Small).
- Use a "brand" typeface for Display and Headline, and a "plain" typeface for Body and Label. The current site's serif headings with a sans body already follow this.

**Color:**
- There are 26 roles in 6 groups: primary, secondary, tertiary, error, surface and outline.
- Always use the intended pairs: `primary` / `on-primary`, `secondary-container` / `on-secondary-container`, and so on.
- `container` colors are fills and are never used for text.

**Accessibility (from M3):**
- Text contrast: **4.5:1** for small text and **3:1** for large text.
- Button containers: **3:1** against the background.
- Touch targets: **48×48** minimum. Pointer targets: **44×44**.
- Use landmarks: one `banner`, one `main`, one `contentinfo`, plus labeled `nav` regions.

**Buttons:**
- Five styles: elevated, filled, tonal, outlined and text.
- Expressive adds XS–XL sizes, square or round shapes, toggle buttons, and a squarer shape when pressed.
- **Use one *filled* button per view for the main action.** Use tonal or outlined buttons for secondary actions such as Pledge.

## 4. General web best practice (beyond Material)

**Performance (Core Web Vitals, measured at the 75th percentile of visits):**
- **LCP ≤ 2.5 s**
- **INP ≤ 200 ms**
- **CLS ≤ 0.1**

The current WordPress/Elementor page loads about 200 assets. A hand-built static site could load around 15.

**Accessibility:**
- Target **WCAG 2.2 AA**.
- Someone must be able to complete a donation with the keyboard alone.
- Every form field needs a visible label.
- Write alt text for images.
- Show a visible focus ring.
- Don't use color as the only signal.

**Donation pages:**
- Show one focused form with no distractions.
- Offer preset amounts.
- Make recurring giving visible.
- Explain the impact ("$X builds …").
- Show trust signals: 501(c)(3) status and the EIN.
- **Make the numbers consistent everywhere.** The live site currently shows 62% next to figures that work out to 40%, a $500K goal next to a $250K goal, and two different deadlines.

**Content priorities for a masjid:**
1. Prayer and Jumuah times
2. Location and directions
3. Donate
4. Programs and events
5. Contact

Visitors on phones are mostly looking for the first two.

**Motion:**
- Wrap every animation in `@media (prefers-reduced-motion: no-preference)`.
- Never animate the prayer times or the donation form.

**Semantics and SEO:**
- Use real headings in order.
- Give each page a unique `<title>` and meta description.
- Add `schema.org` markup: `PlaceOfWorship` / `Mosque` and `NGO`.
- Add Open Graph images so shared links look right in WhatsApp.

## 5. Resources

**Material**
- Material 3 home: https://m3.material.io/
- Building with M3 Expressive (the tactics): https://m3.material.io/blog/building-with-m3-expressive
- The research article: https://design.google/library/expressive-material-design-google-research
- Breakpoints: https://m3.material.io/foundations/layout/applying-layout/window-size-classes
- Shape scale: https://m3.material.io/styles/shape/corner-radius-scale
- Color roles: https://m3.material.io/styles/color/roles
- Accessibility structure: https://m3.material.io/foundations/designing/structure
- Material Theme Builder: generates a full light/dark token set (CSS variables) from one seed color, e.g. the masjid green #075F50 (https://material-foundation.github.io/material-theme-builder/)

**Material on the web**
- The official `@material/web` components appear to be on hold. `@m3e/web` is an active, independent M3 Expressive implementation.
- For a small site, **M3 tokens as plain CSS variables** are lighter and more durable than adopting a component library.

**Web fundamentals**
- Core Web Vitals thresholds: https://web.dev/articles/defining-core-web-vitals-thresholds
- WCAG 2.2 quick reference: https://www.w3.org/WAI/WCAG22/quickref/
- ARIA landmarks: https://www.w3.org/WAI/ARIA/apg/practices/landmark-regions/
- PageSpeed Insights: https://pagespeed.web.dev/
- Lighthouse: built into Chrome DevTools
- axe DevTools: accessibility testing
- WebAIM contrast checker: https://webaim.org/resources/contrastchecker/
- MDN Learn web development: https://developer.mozilla.org/en-US/docs/Learn_web_development

**Donation UX**
- Donorbox on accessible donation pages: https://donorbox.org/nonprofit-blog/donation-page-accessibility
- Fundraise Up on accessibility in nonprofit design: https://fundraiseup.com/blog/accessibility-in-nonprofit-web-design/
