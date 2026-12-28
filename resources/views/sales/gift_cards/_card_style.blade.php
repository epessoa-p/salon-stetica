{{-- Estilo de la tarjeta (detalle e impresión). --}}
<style>
    .gc-card { position: relative; overflow: hidden; border-radius: 18px; padding: 1.3rem 1.4rem; color: #fff; min-height: 210px; display: flex; flex-direction: column;
               background: radial-gradient(circle at 85% 15%, rgba(255,255,255,.25), transparent 40%), linear-gradient(135deg, #A85585, #6d2f55); box-shadow: 0 12px 28px rgba(168, 85, 133, .35);
               -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .gc-card.is-off { filter: grayscale(.85); opacity: .8; }
    .gc-card::after { content: ''; position: absolute; right: -40px; bottom: -40px; width: 160px; height: 160px; border-radius: 50%; background: rgba(255,255,255,.08); }
    .gc-card-top { display: flex; justify-content: space-between; align-items: center; gap: .5rem; }
    .gc-card-brand { font-weight: 800; letter-spacing: .02em; display: flex; align-items: center; gap: .5rem; }
    .gc-card-brand img { height: 34px; max-width: 90px; object-fit: contain; background: #fff; border-radius: 8px; padding: 2px 4px; }
    .gc-card-tag { font-size: .72rem; text-transform: uppercase; letter-spacing: .08em; background: rgba(255,255,255,.18); padding: .2rem .55rem; border-radius: 999px; white-space: nowrap; }
    .gc-card-amount { font-size: 2.3rem; font-weight: 800; margin-top: .7rem; line-height: 1.1; }
    .gc-card-names { font-size: .9rem; opacity: .95; display: flex; flex-direction: column; margin-top: .2rem; }
    .gc-card-msg { font-style: italic; font-size: .88rem; opacity: .9; margin-top: .35rem; }
    .gc-card-bottom { margin-top: auto; padding-top: .7rem; display: flex; justify-content: space-between; align-items: end; gap: .5rem; font-size: .8rem; position: relative; z-index: 1; }
    .gc-card-code { font-family: ui-monospace, monospace; font-size: 1rem; font-weight: 700; letter-spacing: .08em; }
</style>
