@once
<style>
    .gl-pager { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: .25rem 0; }
    .gl-pager-info { font-size: .85rem; color: #6b7280; }
    .gl-pager-info strong { color: #374151; font-weight: 600; }
    .gl-pager-list { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem; list-style: none; margin: 0; padding: 0; }
    .gl-pg { display: inline-flex; align-items: center; justify-content: center; gap: .2rem; min-width: 2.1rem; height: 2.1rem; padding: 0 .7rem;
             border: 1px solid #ecd7e3; border-radius: 999px; background: #fff; color: #A85585; font-size: .85rem; font-weight: 500;
             text-decoration: none; transition: background .15s, color .15s, border-color .15s; }
    .gl-pg i { font-size: .75rem; }
    a.gl-pg:hover { background: #faf5f8; border-color: #A85585; color: #8e436f; }
    .gl-pg.is-active { background: #A85585; border-color: #A85585; color: #fff; box-shadow: 0 2px 6px rgba(168,85,133,.25); }
    .gl-pg.is-disabled { color: #c4c4c4; border-color: #eee; background: #fafafa; cursor: default; }
    .gl-pg.is-dots { border-color: transparent; background: transparent; color: #9ca3af; min-width: 1.5rem; padding: 0; }
    @media (max-width: 576px) {
        .gl-pager { justify-content: center; }
        .gl-pager-info { width: 100%; text-align: center; }
        .gl-pg-text { display: none; }
    }
</style>
@endonce
