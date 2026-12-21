# Theme CSS

Change a size, space, color, or width in `tokens.css`, then build. The theme, the navbar, and
the sitewide footer all read from it.

```
npm ci
npm run build
```

The build writes three files. Commit them with your change, because the site serves them as they are.

| Source | Output |
|---|---|
| `src/css/openlab.css` and its imports | `build/openlab.css` |
| `style.less` | `style.css` |
| `mu-plugins/css/openlab-toolbar.less` | `mu-plugins/css/openlab-toolbar.css` |

## Where a rule goes

- `base/`: HTML elements.
- `layout/`: page width, grid, and line length.
- `components/`: buttons, forms, panels, and other parts that any page can use.
- `components/plugins.css`: plugin markup that can't take a component class.
- `style.less`: rules for one screen or feature. It loads last and wins.

## What to watch for

- Use a token for text, space, and color. Use px only for borders and nudges of 1 to 2px.
- Don't set a fixed height on anything that holds text. Use `min-height`.
- Media queries can't read tokens. Breakpoints are in `less/variables.less`.
- LESS does the math inside `clamp()`, `min()`, and `max()`. Put those in `tokens.css`.
- Member sites load the footer but not the tokens. In `openlab-toolbar.less`, give each token a px
  fallback: `var(--openlab-font-size-small, 14px)`.
- The main menu shows from 1201px, where it has about 20px to spare. A longer menu or a larger base
  size needs a wider breakpoint.
