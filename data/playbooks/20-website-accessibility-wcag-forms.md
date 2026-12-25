---
title: Website Accessibility — WCAG 2.2 AA Contrast, Focus Traps & Mobile 390px Overflow
url: https://eosite.com/tools/
tags: accessibility, wcag, a11y, contrast, focus, keyboard, tap target, mobile, overflow, forms, aria
---

## High-Impact WCAG 2.2 AA Fixes
1. **Color Contrast (>= 4.5:1 normal text, >= 3:1 large text/UI):** Verify muted grays, gradient buttons, and placeholder labels in both dark and light themes using EOSITE's free **Brand Palette & WCAG 2.2 Contrast Studio** (`/tools/`).
2. **Keyboard Focus & Modal Traps:** Ensure every interactive control (`button`, `a`, `input`) has a visible `:focus-visible` ring, modals trap `Tab` and close on `Escape`, and focus returns to the trigger button on close.
3. **Mobile 390px Horizontal Overflow & Tap Targets:** Ensure `min-height: 44px` / `min-width: 44px` on mobile controls and eliminate off-screen overflow from wide `<pre>`/`<table>` elements:
```css
pre, table { max-width: 100%; overflow-x: auto; }
:focus-visible { outline: 2px solid #818cf8; outline-offset: 2px; }
```
Ensure every form input has an explicit `<label for="...">` and `aria-live="polite"` status announcements.
