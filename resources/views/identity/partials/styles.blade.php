<style>
    :root { color-scheme: light; --ink: #18181b; --muted: #71717a; --line: #d4d4d8; --soft: #f4f4f5; --paper: #fff; --blue: #1d4ed8; --red: #b91c1c; --green: #047857; --amber: #b45309; }
    * { box-sizing: border-box; }
    body { font-family: ui-sans-serif, system-ui, sans-serif; margin: 0; color: var(--ink); background: #fafafa; }
    a { color: var(--blue); text-decoration: none; }
    a:hover { text-decoration: underline; }
    input, textarea, select, button { font: inherit; }
    button, .button { border: 1px solid #a1a1aa; background: var(--paper); color: var(--ink); padding: .45rem .7rem; border-radius: 6px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; min-height: 2.25rem; text-decoration: none; }
    button:hover, .button:hover { background: var(--soft); text-decoration: none; }
    button:focus-visible, a:focus-visible, input:focus-visible, textarea:focus-visible, select:focus-visible { outline: 3px solid #93c5fd; outline-offset: 2px; }
    form { margin: 0; }
    .page { display: grid; grid-template-columns: minmax(0, 1fr) 22rem; gap: 1.25rem; padding: 1.25rem; }
    .page-narrow { max-width: 72rem; margin: 0 auto; padding: 1.25rem; }
    .topbar { grid-column: 1 / -1; display: flex; align-items: end; justify-content: space-between; gap: 1rem; border-bottom: 1px solid var(--line); padding-bottom: 1rem; margin-bottom: 1.25rem; }
    h1 { font-size: 1.55rem; line-height: 1.1; margin: 0 0 .25rem; }
    h2 { font-size: 1rem; margin: 0 0 .7rem; }
    h3 { font-size: 1.1rem; margin: 0; }
    .muted { color: var(--muted); }
    .stats { display: grid; grid-template-columns: repeat(12, minmax(5.5rem, 1fr)); gap: .5rem; margin-bottom: 1rem; }
    .stat { border: 1px solid var(--line); background: var(--paper); border-radius: 8px; padding: .65rem; }
    .stat strong { display: block; font-size: 1.25rem; font-variant-numeric: tabular-nums; }
    .stat span { color: var(--muted); font-size: .8rem; }
    .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; margin-bottom: 1rem; }
    .tabs { display: flex; flex-wrap: wrap; gap: .4rem; }
    .tab { border: 1px solid var(--line); color: var(--ink); background: var(--paper); border-radius: 999px; padding: .4rem .75rem; font-size: .9rem; }
    .tab.active { background: #172554; border-color: #172554; color: #fff; }
    .search { display: flex; gap: .4rem; margin-left: auto; }
    .search input, .inline-create input { border: 1px solid var(--line); border-radius: 6px; min-height: 2.25rem; padding: .45rem .6rem; min-width: 15rem; }
    .search input { width: 24rem; }
    .candidate-list { display: grid; gap: .75rem; }
    .candidate, .panel { border: 1px solid var(--line); background: var(--paper); border-radius: 8px; padding: .85rem; }
    .candidate { max-height: 80rem; overflow: hidden; transform-origin: top center; transition: opacity 160ms ease, transform 160ms ease, max-height 180ms ease, padding 180ms ease, border-width 180ms ease, margin 180ms ease; }
    .candidate.is-exiting { opacity: 0; transform: translateY(-6px) scale(.985); max-height: 0; padding-top: 0; padding-bottom: 0; border-width: 0; margin-top: -.75rem; pointer-events: none; }
    .bundle { border-color: #93c5fd; background: #eff6ff; }
    .bundle-form, .stack { display: grid; gap: .7rem; }
    .bundle-fields, .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
    .bundle-fields input, .bundle-fields textarea, .form-grid input, .form-grid textarea, .form-grid select { border: 1px solid var(--line); border-radius: 6px; min-height: 2.25rem; padding: .45rem .6rem; width: 100%; }
    .bundle-fields textarea, .form-grid textarea, .full { grid-column: 1 / -1; }
    textarea { resize: vertical; }
    .source-check { display: flex; gap: .5rem; align-items: baseline; }
    .source-check input { margin-top: .2rem; }
    .candidate-header { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 1rem; align-items: start; margin-bottom: .75rem; }
    .meta-row { display: flex; flex-wrap: wrap; gap: .35rem; margin-top: .4rem; }
    .pill { display: inline-flex; align-items: center; gap: .25rem; border: 1px solid var(--line); background: var(--soft); border-radius: 999px; padding: .18rem .5rem; font-size: .78rem; color: #3f3f46; white-space: nowrap; }
    .pill.high { color: var(--green); border-color: #86efac; background: #f0fdf4; }
    .pill.low { color: var(--amber); border-color: #fcd34d; background: #fffbeb; }
    .pill.noise { color: var(--red); border-color: #fca5a5; background: #fef2f2; }
    .sources { display: grid; gap: .5rem; margin: .8rem 0; }
    .source-group { display: grid; grid-template-columns: 8rem minmax(0, 1fr); gap: .75rem; border-top: 1px solid #e4e4e7; padding-top: .55rem; }
    .source-type { font-weight: 700; color: #52525b; text-transform: uppercase; font-size: .75rem; letter-spacing: .04em; }
    .source-list { display: grid; gap: .35rem; }
    .source-line { display: flex; flex-wrap: wrap; gap: .35rem; align-items: baseline; min-width: 0; }
    .source-label { font-weight: 650; }
    .ref { color: var(--muted); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .76rem; overflow-wrap: anywhere; }
    .actions { display: flex; flex-wrap: wrap; gap: .45rem; justify-content: flex-end; }
    .accept-form { display: grid; grid-template-columns: minmax(12rem, 20rem) auto; gap: .45rem; align-items: start; }
    .accept-form textarea { border: 1px solid var(--line); border-radius: 6px; min-height: 2.25rem; padding: .45rem .6rem; resize: vertical; }
    .primary { background: #14532d; border-color: #14532d; color: #fff; }
    .danger { border-color: #fca5a5; color: var(--red); }
    .side { display: grid; align-content: start; gap: 1rem; }
    .inline-create { display: grid; gap: .5rem; }
    .inline-create input { min-width: 0; width: 100%; }
    .compact-list { display: grid; gap: .45rem; margin: 0; padding: 0; list-style: none; max-height: 22rem; overflow: auto; }
    .compact-list li { display: flex; justify-content: space-between; gap: .75rem; border-top: 1px solid #e4e4e7; padding-top: .45rem; }
    .empty { border: 1px dashed var(--line); background: var(--paper); border-radius: 8px; padding: 1rem; color: var(--muted); }
    @media (max-width: 980px) {
        .page { grid-template-columns: 1fr; }
        .stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .search { margin-left: 0; width: 100%; }
        .search input { min-width: 0; width: 100%; }
        .bundle-fields, .form-grid { grid-template-columns: 1fr; }
        .candidate-header, .source-group { grid-template-columns: 1fr; }
        .actions { justify-content: flex-start; }
        .accept-form { grid-template-columns: 1fr; width: 100%; }
    }
</style>
