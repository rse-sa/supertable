@once
    <style>
        [x-cloak] { display: none !important; }

        .st-shimmer { position: relative; overflow: hidden; height: .75rem; border-radius: .375rem; background: rgb(226 232 240); }
        .dark .st-shimmer { background: rgb(55 65 81); }
        .st-shimmer::after {
            content: ''; position: absolute; inset: 0; transform: translateX(-100%);
            background: linear-gradient(90deg, transparent, rgb(255 255 255 / .55), transparent);
            animation: st-shimmer 1.2s ease-in-out infinite;
        }
        .dark .st-shimmer::after { background: linear-gradient(90deg, transparent, rgb(255 255 255 / .08), transparent); }
        [dir="rtl"] .st-shimmer::after { animation-name: st-shimmer-rtl; }
        @keyframes st-shimmer { to { transform: translateX(100%); } }
        @keyframes st-shimmer-rtl { from { transform: translateX(100%); } to { transform: translateX(-100%); } }

        /* new rows fade up; rows kept between loads aren't re-created, so they don't animate */
        .st-row { animation: st-row-in .22s ease-out both; }
        @keyframes st-row-in { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }

        /* x-transition doesn't run on x-for children, so chips and pills pop in with css */
        .st-pop { animation: st-pop .18s ease-out both; }
        @keyframes st-pop { from { opacity: 0; transform: scale(.75); } to { opacity: 1; transform: none; } }

        .st-sort-icon { transition: transform .2s ease, color .2s ease; }
        .st-sort-asc { transform: rotate(180deg); }

        .st-progress { position: absolute; inset-inline: 0; top: 0; height: 2px; overflow: hidden; }
        .st-progress::after {
            content: ''; position: absolute; inset-block: 0; width: 40%;
            background: currentColor; animation: st-progress 1s ease-in-out infinite;
        }
        @keyframes st-progress { from { inset-inline-start: -40%; } to { inset-inline-start: 100%; } }

        @media (prefers-reduced-motion: reduce) {
            .st-table *, .st-table *::after { animation: none !important; transition: none !important; }
        }
    </style>
@endonce
