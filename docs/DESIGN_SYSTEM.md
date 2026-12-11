# Betly Design System

Betly's visual identity is a warm paper canvas, forest-green brand surfaces, restrained amber/rose accents, Sora headlines, Instrument Sans body copy and JetBrains Mono data labels.

---

## Typography

| Role | Font | Weights | Usage |
| --- | --- | --- | --- |
| Display / headings | **Sora** | 600, 700, 800 | Page titles, big numbers, section headings |
| Body / UI | **Instrument Sans** | 400, 500, 600, 700 | Paragraphs, labels, buttons, navigation |
| Data / mono | **JetBrains Mono** | 400, 500, 600 | Probabilities, times, odds, uppercase micro-labels |

### Rules

- Headlines use tight tracking, about `-0.04em`.
- Micro-labels use uppercase tracking around `0.12em–0.18em`.
- Body text uses roughly `1.5–1.6` line height.
- Probabilities and match times always use the mono font.

---

## Light palette

| Token | Hex | Usage |
| --- | --- | --- |
| Canvas | `#F5F7F4` | App/page background |
| Surface | `#FFFFFF` | Cards, inputs, sheets |
| Ink | `#1C1E19` | Main text |
| Brand | `#1F7A4D` | Primary actions, active states |
| Brand deep | `#0D3926` | Brand band, dark green panels |
| Brand soft | `#EDF4EE` | Soft green badges and highlights |
| Amber | `#B18A3D` | Warnings, medium confidence |
| Rose | `#B45F5F` | Errors, live indicators, losses |
| Sky | `#4C8795` | Informational accents |
| Line | `#E8ECE7` | Borders and dividers |

### Web-specific aliases

```css
--color-ink-950: #F5F7F4;   /* page background */
--color-ink-900: #FAFBF9;
--color-ink-850: #FFFFFF;   /* cards */
--color-electric-300: #1D7047;
--color-electric-400: #2E8B5A;
--color-electric-500: #23784D;
--color-electric-600: #1A5D3C;
```

### Brand band gradient

```text
#0D3926 → #124A32 → #0F3E2B
```

---

## Dark palette

| Token | Hex |
| --- | --- |
| Canvas | `#0D110E` |
| Surface | `#151A16` |
| Ink | `#F1F4EE` |
| Brand | `#57B585` |
| Brand deep | `#0B2C1E` |
| Brand soft | `#173224` |
| Amber | `#D9B266` |
| Rose | `#D98A86` |
| Sky | `#83B6C6` |
| Line | `#252E26` |

---

## Shape and spacing

- Chips: `9px` radius
- Inputs/buttons: `12px` radius
- Cards: `14px` radius
- Brand bands: `16px` radius
- Spacing scale: `4 / 8 / 12 / 16 / 20 / 24 / 32px`
- Status treatment: pills for Won, Lost, Void, Live, Pro and confidence.

---

## Implementation references

- Web theme variables: `public/assets/app.css`
- Web crest fallback: `resources/views/components/team-crest.blade.php`
- Mobile colours: `mobile/lib/core/theme/app_colors.dart`
- Mobile typography: `mobile/lib/core/theme/app_theme.dart`
- Mobile components: `mobile/lib/core/widgets/`
