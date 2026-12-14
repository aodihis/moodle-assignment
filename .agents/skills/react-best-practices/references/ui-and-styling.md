# UI and styling

## Shared components

- Import shared components from `@app/ui`, not from a path inside the package.
- `packages/ui` holds generic, app-agnostic components. It only has `Button` so far.
- Export a new component from `packages/ui/src/index.ts`.

## Tailwind

- Style with Tailwind utility classes. Write custom CSS only when Tailwind cannot express the style.
- Tailwind scans `packages/ui` through the `@source` line in
  `apps/frontend/src/styles/index.css`. Keep that line.
- There are no theme tokens or class helpers yet. Follow the palette the neighbouring components use.
- Do not build class names from dynamic fragments, because Tailwind cannot detect them.
- Design for narrow screens first, and add `sm:`, `md:` and `lg:` modifiers for larger ones.
