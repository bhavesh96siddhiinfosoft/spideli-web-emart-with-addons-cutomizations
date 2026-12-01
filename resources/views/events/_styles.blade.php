{{-- F5: the look of the event pages (cards, event page, tickets), scoped to .spd-ev-* so nothing else changes.
     The accent is the section's own colour (the section_color cookie, as the header uses). --}}
@php
    $evAccent = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_COOKIE['section_color'] ?? '')) ? $_COOKIE['section_color'] : '#7b2ff7';
@endphp
<style>
    :root { --ev-accent: {{ $evAccent }}; --ev-accent-soft: {{ $evAccent }}1a; }
    /* cards */
    .spd-ev-card { border: 1px solid #eef0f3; border-radius: 14px; overflow: hidden; background: #fff; transition: box-shadow .2s, transform .2s; height: 100%; }
    .spd-ev-card:hover { box-shadow: 0 10px 24px rgba(20, 20, 43, .10); transform: translateY(-2px); }
    .spd-ev-card .spd-ev-img { position: relative; display: block; }
    .spd-ev-card .spd-ev-img img { width: 100%; height: 170px; object-fit: cover; display: block; }
    .spd-ev-date { position: absolute; right: 10px; bottom: -18px; background: #fff; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,.12); text-align: center; padding: 4px 10px; line-height: 1.1; }
    .spd-ev-date .d { display: block; font-size: 18px; font-weight: 700; color: var(--ev-accent); }
    .spd-ev-date .m { display: block; font-size: 11px; font-weight: 600; text-transform: uppercase; color: #555; }
    .spd-ev-card .spd-ev-pill { position: absolute; left: 10px; top: 10px; }
    .spd-ev-card .spd-ev-body { padding: 14px 14px 12px; }
    .spd-ev-cat { display: inline-block; font-size: 11px; font-weight: 600; color: var(--ev-accent); background: var(--ev-accent-soft); border-radius: 20px; padding: 2px 10px; margin-bottom: 6px; }
    .spd-ev-title { font-size: 16px; font-weight: 700; margin: 0 0 6px; line-height: 1.3; }
    .spd-ev-title a { color: #14142b; }
    .spd-ev-meta { font-size: 13px; color: #6b7280; margin-bottom: 3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .spd-ev-meta i { width: 16px; color: var(--ev-accent); }
    .spd-ev-foot { display: flex; align-items: center; justify-content: space-between; border-top: 1px dashed #e5e7eb; margin-top: 10px; padding-top: 10px; }
    .spd-ev-price small { display: block; font-size: 11px; color: #9ca3af; }
    .spd-ev-price strong { font-size: 16px; color: #14142b; }
    .spd-ev-btn { background: var(--ev-accent); color: #fff !important; border-radius: 20px; padding: 5px 16px; font-size: 13px; font-weight: 600; }
    .spd-ev-btn:hover { opacity: .9; }
    .spd-ev-grid > div { margin-bottom: 24px; }
    /* event page */
    .spd-ev-hero img { width: 100%; height: 100%; min-height: 320px; max-height: 420px; object-fit: cover; border-radius: 16px; }
    .spd-ev-panel { border: 1px solid #eef0f3; border-radius: 16px; background: #fff; padding: 24px; }
    .spd-ev-panel h4.spd-ev-h { font-size: 18px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; }
    .spd-ev-panel h4.spd-ev-h i { color: var(--ev-accent); margin-right: 10px; }
    .spd-ev-row { display: flex; align-items: flex-start; margin-bottom: 14px; }
    .spd-ev-row .ic { width: 40px; height: 40px; border-radius: 12px; background: var(--ev-accent-soft); color: var(--ev-accent); display: flex; align-items: center; justify-content: center; margin-right: 12px; flex-shrink: 0; font-size: 18px; }
    .spd-ev-row .lb { display: block; font-size: 12px; color: #9ca3af; }
    .spd-ev-row .vl { display: block; font-size: 14px; font-weight: 600; color: #14142b; }
    .spd-ev-from { background: var(--ev-accent-soft); border-radius: 12px; padding: 12px 16px; margin: 6px 0 16px; }
    .spd-ev-from small { color: #6b7280; display: block; }
    .spd-ev-from strong { font-size: 24px; color: var(--ev-accent); }
    .spd-ev-buy { background: var(--ev-accent); border: 0; color: #fff !important; border-radius: 12px; padding: 12px; font-weight: 700; width: 100%; display: block; text-align: center; }
    .spd-ev-type { display: flex; align-items: center; border: 1px solid #eef0f3; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px; }
    .spd-ev-type.off { opacity: .55; }
    .spd-ev-type .nm { font-weight: 700; color: #14142b; }
    .spd-ev-type .pr { font-weight: 700; color: var(--ev-accent); min-width: 110px; text-align: right; margin-right: 18px; }
    .spd-ev-type .left { font-size: 12px; color: #6b7280; }
    .spd-ev-qty { display: flex; align-items: center; border: 1px solid #d1d5db; border-radius: 10px; overflow: hidden; }
    .spd-ev-qty button { border: 0; background: #f3f4f6; width: 34px; height: 36px; font-size: 18px; line-height: 1; color: #14142b; }
    .spd-ev-qty input { width: 56px; height: 36px; border: 0; text-align: center; font-weight: 700; -moz-appearance: textfield; }
    .spd-ev-qty input::-webkit-outer-spin-button, .spd-ev-qty input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .spd-ev-qty.err { border-color: #dc3545; }
    .spd-ev-method { display: flex; align-items: center; border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px 14px; margin-bottom: 8px; cursor: pointer; }
    .spd-ev-method input { margin-right: 10px; }
    .spd-ev-total { display: flex; justify-content: space-between; align-items: center; border-top: 1px dashed #e5e7eb; padding-top: 14px; margin-top: 10px; }
    .spd-ev-total strong { font-size: 22px; color: #14142b; }
    .spd-ev-text { white-space: pre-line; color: #4b5563; line-height: 1.6; }
    .spd-ev-doc { display: flex; align-items: center; border: 1px solid #eef0f3; border-radius: 10px; padding: 10px 12px; margin-bottom: 8px; color: #14142b; }
    .spd-ev-doc i { color: #dc3545; font-size: 22px; margin-right: 10px; }
    .spd-ev-map iframe { width: 100%; height: 240px; border: 0; border-radius: 12px; }
    /* tickets */
    .spd-ev-ticket { display: flex; border-radius: 16px; background: #fff; box-shadow: 0 6px 20px rgba(20, 20, 43, .08); overflow: hidden; margin-bottom: 24px; position: relative; }
    .spd-ev-ticket .main { flex: 1; padding: 20px 22px; border-left: 6px solid var(--ev-accent); }
    .spd-ev-ticket .main h5 { font-weight: 700; margin-bottom: 4px; color: #14142b; }
    .spd-ev-ticket .kv { display: flex; flex-wrap: wrap; margin-top: 12px; }
    .spd-ev-ticket .kv div { width: 50%; margin-bottom: 10px; }
    .spd-ev-ticket .kv small { display: block; color: #9ca3af; font-size: 11px; text-transform: uppercase; letter-spacing: .3px; }
    .spd-ev-ticket .kv span { font-weight: 600; color: #14142b; font-size: 14px; overflow-wrap: anywhere; }
    @media (max-width: 575px) { .spd-ev-ticket .kv div { width: 100%; } }
    .spd-ev-ticket .stub { width: 230px; border-left: 2px dashed #e5e7eb; padding: 18px; text-align: center; position: relative; background: #fafafa; }
    .spd-ev-ticket .stub:before, .spd-ev-ticket .stub:after { content: ""; position: absolute; left: -12px; width: 22px; height: 22px; border-radius: 50%; background: #f5f6f8; }
    .spd-ev-ticket .stub:before { top: -11px; } .spd-ev-ticket .stub:after { bottom: -11px; }
    .spd-ev-ticket .code { font-family: monospace; font-size: 16px; font-weight: 700; letter-spacing: 2px; color: #14142b; margin-top: 8px; }
    .spd-ev-ticket.done { opacity: .7; }
    .spd-ev-stamp { display: inline-block; border: 2px solid currentColor; border-radius: 8px; padding: 6px 14px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; margin-top: 50px; }
    @media (max-width: 767px) { .spd-ev-ticket { flex-direction: column; } .spd-ev-ticket .stub { width: 100%; border-left: 0; border-top: 2px dashed #e5e7eb; } .spd-ev-type { flex-wrap: wrap; } }
    @media print { header, footer, .siddhi-menu-fotter, #select_store_model, .no-print { display: none !important; } .spd-ev-ticket { box-shadow: none; border: 1px solid #ddd; page-break-inside: avoid; } }
</style>
