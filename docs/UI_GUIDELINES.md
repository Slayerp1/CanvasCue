# CanvasCue UI Guidelines

This document serves as the source of truth for all frontend UI development in the CanvasCue platform. Its primary goal is to ensure consistency, maintainability, and proper use of our design system.

**All AI agents and developers must adhere to these rules when building or modifying UI components.**

## 1. Strict Tailwind Utility Usage

CanvasCue uses **Tailwind CSS v4**. We rely exclusively on Tailwind's utility classes. 

### 🚫 Anti-Patterns (Do NOT use)
- **Arbitrary Values:** Never use arbitrary pixel or hex values if a standard token exists.
  - ❌ `text-[14px]`
  - ❌ `w-[350px]`
  - ❌ `bg-[#333]`
  - ❌ `border-[#e5e7eb]`

### ✅ Best Practices (DO use)
- **Standard Tokens:** Use the closest matching Tailwind scale value.
  - ✅ `text-sm` (equivalent to 14px, which is our global base font size)
  - ✅ `text-base` (for 16px)
  - ✅ `max-w-md` or `w-80`
  - ✅ `bg-slate-800` or theme semantic colors like `bg-primary`

## 2. Color Palette & Theming (Light/Dark Mode)

CanvasCue supports both Light and Dark modes via CSS variables defined in `platform/resources/css/app.css`.

- **Semantic Colors Only:** Always use semantic color classes rather than specific color names when referring to UI structure.
  - ✅ Backgrounds: `bg-background`, `bg-card`, `bg-popover`, `bg-muted`
  - ✅ Text: `text-foreground`, `text-muted-foreground`, `text-primary-foreground`
  - ✅ Borders: `border-border`, `border-input`
  - ✅ Accents/Actions: `bg-primary`, `bg-destructive`, `bg-secondary`
- **Do not hardcode colors** that will break in dark mode (e.g., hardcoding a white background `bg-white` instead of `bg-card` or `bg-background`).

## 3. Component Construction Rules

When building new components (Popups, Modals, Buttons, Dialogs, etc.):

- **Do not write custom CSS:** Avoid creating new classes in `app.css` (like `.btn-primary`). Everything should be styled using Tailwind utility classes directly in the React (`.tsx`) files.
- **Radix UI Primitives:** For interactive elements (Dialogs, Popovers, Dropdowns, Selects), we wrap Radix UI primitives. Pass Tailwind classes directly to these primitives or their wrappers.

### Example: Standard Popup / Modal Content
```tsx
// ❌ Incorrect: Using arbitrary values and custom CSS
<div className="w-[400px] bg-[#fff] text-[#333] rounded-[8px] p-[16px] popup-shadow">
  ...
</div>

// ✅ Correct: Using standard Tailwind tokens and semantic colors
<div className="w-full max-w-sm bg-popover text-popover-foreground rounded-lg border border-border shadow-lg p-4">
  ...
</div>
```

### Example: Standard Primary Button
```tsx
// ❌ Incorrect: Using custom classes defined in CSS
<button className="btn-primary">
  Save Changes
</button>

// ✅ Correct: Using Tailwind utility classes directly
<button className="inline-flex items-center justify-center rounded-md text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring bg-primary text-primary-foreground hover:bg-primary/90 px-4 py-2">
  Save Changes
</button>
```
*(Note: If a component is reused often, encapsulate the styling within a React component like `<Button />` rather than a CSS class).*

## 4. Refactoring Legacy Custom CSS

If you encounter legacy custom CSS classes in `app.css` (e.g., `.settings-section-title`, `.settings-back-button`), **refactor them into Tailwind utilities** within the React component when making modifications to those areas.

- **Example Refactor:**
  - Old CSS: `.settings-section-title { font-size: 14px; font-weight: 600; color: #44403c; }`
  - New React Usage: `<h2 className="text-sm font-semibold text-stone-700">...</h2>` (or `text-foreground`).

## Summary

1. Always use **standard Tailwind classes**.
2. Never use **arbitrary `-[value]` syntax** unless absolutely necessary for a one-off dynamic value that doesn't fit the design system.
3. Use **semantic CSS variables** (e.g., `bg-background`, `text-primary`) to ensure dark mode works automatically.
4. Keep all styling inside the `.tsx` files; do not add new classes to `app.css`.
