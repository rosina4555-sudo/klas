# AGENTS.md: Course-selling learning portal

## Product
People browse courses, buy one, and get access to it. The interface must feel like a well-made course catalogue: calm, clear and specific. It must not feel like a generic SaaS landing page.

Priorities, in order: find a course, judge whether it is worth the money, pay without doubt, start learning, resume where you left off.

## How to work
- Make small, targeted changes. Do not touch unrelated code.
- Before building a new screen, state its single main job and sketch its layout in a few lines.
- Reuse existing components and tokens. Ask before adding a dependency.
- Never invent content: no fake testimonials, ratings, student counts, discounts or countdowns. If data is missing, hide the block or ask.

## Stack
Vue 3 (Composition API, `<script setup>`), Tailwind CSS, lucide-vue-next. PHP backend with controller, service and repository layers, PDO with prepared statements, PSR-7.

## Color
Use these tokens only. No raw hex values in components.

| Token | Light | Dark | Use |
|---|---|---|---|
| `--bg` | `#FFFFFF` | `#101815` | Page |
| `--surface` | `#F3F6F4` | `#18231F` | Sidebars, panels, inputs |
| `--text` | `#14231F` | `#E8EFEB` | Headings and body |
| `--muted` | `#55635E` | `#A3B3AC` | Secondary text |
| `--line` | `#D9E0DC` | `#2C3B35` | Dividers, borders |
| `--primary` | `#0F5C4A` | `#5CC2A5` | Buttons, links, progress |
| `--on-primary` | `#FFFFFF` | `#0C1A15` | Text on primary |
| `--accent` | `#F2B705` | `#F2C53D` | "Continue learning" marker only |
| `--danger` | `#B3261E` | `#FF8A80` | Errors, destructive actions |

- About 90% of any screen is neutral. Green means "you can act here".
- Accent is never used as text on a light background.
- Text contrast is at least 4.5:1. Never rely on color alone to show a state.

## Typography
- Headings: **Bricolage Grotesque**, weights 600 and 700.
- Body and UI: **Source Sans 3**, weights 400 and 600.
- Scale (px): 14, 16, 18, 22, 28, 36, 48. Body is at least 16.
- Line height: 1.6 for body, 1.15 for headings. Lines under 75 characters.
- Sentence case everywhere.

## Layout
- Spacing scale: 4, 8, 12, 16, 24, 32, 48, 64, 96.
- Left-align text. Center only short empty states.
- Content width: 1200px maximum. Lesson text: 70ch.
- Radius: 6px for controls, 10px for course covers, 0 for full-width bands.
- Separate things with space first, a line second, a box last. Never nest cards.
- Shadows only on things that float: menus, dialogs, toasts.
- Design at 360px wide first. Touch targets at least 44px.

## Screens
**Home / catalogue.** Real courses are visible without scrolling. Search and category filters sit above the list. No giant marketing hero.

**Course card.** Cover (16:9), title, instructor, lesson count and total length, price. The whole card is one link. No badges unless the data is real.

**Course page.** Left: what you will learn, full curriculum, instructor, requirements. Right: a sticky purchase panel with price, what is included and one buy button. On mobile the panel becomes a bottom bar. Free preview lessons are clearly playable.

**Checkout.** One page: course, price in GHS, payment method, total. No surprise fees and no distractions.

**My learning.** The last lesson comes first with a "Continue" button, then other courses with progress shown as "7 of 20 lessons".

**Lesson player.** Video, lesson title, previous and next, curriculum sidebar that collapses on mobile. Remember playback position.

## Banned (the AI-slop list)
- Purple or blue gradients, gradient text, glowing blobs, glassmorphism
- Emoji as icons; sparkle icons
- A grid of three identical icon-title-text "feature" cards
- Small all-caps labels above headings
- One word in a headline colored or italicised for effect
- Fade-up animations on scroll, hover lift on every card
- Fake dashboards, AI-generated people, stock illustrations
- Copy such as "Unlock your potential", "Elevate", "Seamless", "Embark on your journey"

## Motion
Only in response to a user action (open, close, confirm), 150 to 200ms, ease-out. Respect `prefers-reduced-motion`.

## Writing
- Plain verbs. Buttons say what happens: "Buy for GH₵ 120", "Start lesson", "Save changes".
- Errors say what happened and what to do next.
- Empty states offer one next step: "You have no courses yet. Browse courses."

## States
Every data view needs loading (skeleton matching the layout), empty, error with retry, and success. Payment also needs pending, failed and already-owned.

## Accessibility
Semantic HTML, visible focus ring, full keyboard use, labels on every input, alt text on covers, captions support in the player.

## Purchases and access (strict)
Payment provider: Paystack (card and mobile money).

1. The server reads the price from the database. Never trust an amount from the client. Store money as integer pesewas.
2. The server creates a pending order with a unique reference, then initialises the payment.
3. Grant access only after the server confirms success: verify the webhook signature (`x-paystack-signature`), then check status, amount, currency and reference.
4. The redirect back to the site is not proof of payment. Show "Confirming payment" until the order is confirmed.
5. Handling must be idempotent: a repeated webhook creates one enrollment, enforced by a unique key on (user_id, course_id).
6. Every lesson, file and video request checks enrollment on the server. Hiding a button is not access control.
7. Serve paid video and files through short-lived signed URLs.
8. Refunds revoke access and keep the order history.

## Done means
- Works at 360px and 1440px, in light and dark
- All states present and keyboard usable
- Nothing from the banned list
- Access rules tested: not logged in, logged in without purchase, purchased, refunded
