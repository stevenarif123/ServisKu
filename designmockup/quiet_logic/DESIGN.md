# Design System Specification: The Serene Architect

This design system is a comprehensive framework for a service management environment that prioritizes cognitive ease, professional authority, and tactile depth. Moving beyond the "standard SaaS" aesthetic, this system utilizes a "High-End Editorial" approach, treating digital interfaces as layered, physical workspaces rather than flat screens.

---

## 1. Overview & Creative North Star: "The Digital Curator"

The Creative North Star for this system is **The Digital Curator**. 

In a service management context, users are often overwhelmed by data density. This system acts as a curator, using intentional asymmetry, breathing room, and tonal depth to guide the eye. We break the "template" look by favoring wide margins and shifting content slightly off-center to create a bespoke, editorial feel. 

**Key Principles:**
*   **Quiet Authority:** Professionalism through restraint, not decoration.
*   **Tonal Architecture:** Structure is defined by light and shade, not lines.
*   **Contextual Depth:** Elements don't just "sit" on the screen; they are layered in a 3D space using Material-inspired surface tiers.

---

## 2. Colors: Tonal Atmosphere

This palette avoids the harshness of pure blacks and high-contrast separators. Instead, it relies on a sophisticated range of "cool neutrals" and a singular, deep professional blue.

### Core Palette
*   **Primary (`#3C608A`):** The "Deep Professional Blue." Used sparingly for high-intent actions.
*   **Surface (`#F7F9FB`):** The base of the application. A soft, "paper-white" that reduces eye strain.
*   **On-Surface (`#2A3439`):** A deep charcoal, never pure black, ensuring high readability with a softer edge.

### The "No-Line" Rule
**Strict Mandate:** Designers are prohibited from using 1px solid borders to section off the UI. 
Instead, boundaries must be defined by background color shifts. A `surface-container-low` (`#F0F4F7`) section sitting on a `surface` (`#F7F9FB`) background is the primary method for defining modules.

### Surface Hierarchy & Nesting
Treat the UI as stacked sheets of fine paper. 
1.  **Base:** `surface` (`#F7F9FB`)
2.  **Navigation/Sidebars:** `surface-container-low` (`#F0F4F7`)
3.  **Content Cards:** `surface-container-lowest` (`#FFFFFF`) to create a "lifted" appearance.
4.  **Popovers/Modals:** `surface-bright` (`#F7F9FB`) with Glassmorphism.

### The "Glass & Gradient" Rule
To add "soul," primary CTAs should not be flat. Use a subtle linear gradient from `primary` (`#3C608A`) to `primary_dim` (`#2F547D`). For floating overlays (like tooltips or dropdowns), use `surface_container_lowest` at 80% opacity with a `20px` backdrop blur.

---

## 3. Typography: Editorial Clarity

We utilize **Inter** for its neutral, highly legible characteristics, but we apply it with editorial spacing to elevate the brand.

| Level | Token | Size | Weight | Character Spacing |
| :--- | :--- | :--- | :--- | :--- |
| **Display** | `display-md` | 2.75rem | 600 (Semi-Bold) | -0.02em |
| **Headline** | `headline-sm` | 1.5rem | 500 (Medium) | -0.01em |
| **Title** | `title-md` | 1.125rem | 600 (Semi-Bold) | 0 |
| **Body** | `body-md` | 0.875rem | 400 (Regular) | 0 |
| **Label** | `label-md` | 0.75rem | 600 (Bold) | +0.05em (Caps) |

**Editorial Note:** Use `display-md` for empty states and dashboard summaries to create a sense of "prestige." Pair it with generous `body-md` line-height (1.6) to ensure the workspace feels calm and readable.

---

## 4. Elevation & Depth: Tonal Layering

Traditional drop shadows are often "muddy." This system replaces them with **Ambient Shadows** and **Tonal Layering**.

*   **The Layering Principle:** To highlight a card, place a `surface-container-lowest` (#FFFFFF) card on a `surface-container` (#E8EFF3) background. This creates a natural "step-up" without any CSS shadow.
*   **Ambient Shadows:** When an element must float (e.g., a Modal), use:
    *   `box-shadow: 0 12px 32px -4px rgba(42, 52, 57, 0.08);`
    *   The shadow color is derived from `on-surface`, not black, ensuring it looks like natural light.
*   **The "Ghost Border":** If a border is required for accessibility, use `outline-variant` (`#A9B4B9`) at **20% opacity**. It should be felt, not seen.

---

## 5. Components: Purposeful Primitives

### Buttons
*   **Primary:** Gradient of `primary` to `primary_dim`. Rounded `0.75rem` (md). No border. White text (`on_primary`).
*   **Secondary:** `surface-container-high` background with `on_surface` text.
*   **Tertiary:** Ghost style. No background. `primary` text. Use for low-emphasis actions like "Cancel."

### Cards & Lists
*   **Rule:** Forbid divider lines. 
*   **Execution:** Separate list items using `12px` of vertical white space. Use a subtle `surface-container-low` hover state to indicate interactivity.
*   **Rounding:** Always use `lg` (1rem) for containers and `md` (0.75rem) for inner elements to create a nested "nested radius" effect.

### Input Fields
*   **Style:** Minimalist. Background is `surface-container-lowest`. 
*   **State:** On focus, the field should not gain a heavy border. Instead, use a 2px `primary` bottom-bar or a subtle `primary` glow (using the Ghost Border fallback).

### Service-Specific Components
*   **Status Indicators:** Use `tertiary_container` for "In Progress" and `primary_container` for "Scheduled." Use soft, pill-shaped chips (`full` rounding) with `label-md` uppercase text.

---

## 6. Do’s and Don’ts

### Do
*   **Do** use asymmetrical layouts (e.g., a wide left column for data and a narrow right column for meta-info).
*   **Do** utilize "Surface Dim" for inactive or backgrounded states to keep the user focused on the active task.
*   **Do** embrace white space. If a screen feels "empty," it is working.

### Don’t
*   **Don’t** use 100% opaque borders. They create "visual noise" that clutters the service management workflow.
*   **Don’t** use high-contrast dark backgrounds for sidebars. Use `surface-container-low` to maintain the "calm workspace" feel.
*   **Don’t** use standard "drop shadows" on every card. Let the background color shifts do the work.