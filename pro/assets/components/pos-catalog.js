// -- CSS --

function posCatalogCSS() {
    if (document.getElementById('pos-catalog-css')) return;

    const css = ''
        + '.pos-cat{--po-surface:#FFF;--po-sunken:#F9FAFB;--po-line:#E5E7EB;--po-line-hi:#D1D5DB;--po-ink:#111827;--po-ink-2:#374151;--po-muted:#6B7280;--po-hover:#F3F4F6;'
        + '--po-brand:rgb(var(--brand-600,192 90 64));--po-brand-ink:rgb(var(--brand-700,160 72 51));--po-brand-soft:rgb(var(--brand-50,253 243 240));--po-brand-line:rgb(var(--brand-200,243 199 186));'
        + '--po-ring:rgb(var(--brand-600,192 90 64) / .18);--po-main:rgb(var(--primary-rgb,41 37 36));gap:10px;color:var(--po-ink)}'
        + 'body.dark-mode .pos-cat{--po-surface:var(--dk-card,#1F2A37);--po-sunken:var(--dk-sunken,#1a2332);--po-line:var(--dk-line,#374151);--po-line-hi:var(--dk-line-hi,#4B5563);--po-ink:var(--dk-text,#f5f5f5);--po-ink-2:#D1D5DB;'
        + '--po-muted:var(--dk-muted,#9CA3AF);--po-hover:var(--dk-row-hover,#334155);--po-brand-ink:rgb(var(--brand-200,243 199 186));--po-brand-soft:rgb(var(--brand-600,192 90 64) / .16);--po-brand-line:rgb(var(--brand-600,192 90 64) / .45)}'
        + '.pos-cat p{margin:0}'

        + '.pos-cat-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px;flex-shrink:0}'
        + '.pos-cat-search{position:relative;flex:1 1 260px;min-width:0}'
        + '.pos-cat-search > svg{position:absolute;left:12px;top:50%;width:16px;height:16px;margin-top:-8px;color:var(--po-muted);pointer-events:none}'
        + 'input.pos-cat-q{display:block;width:100%;height:44px !important;margin:0;padding:0 64px 0 38px;border:1px solid var(--po-line-hi);border-radius:10px;background:var(--po-surface);color:var(--po-ink);font-size:14px;line-height:1.2;outline:none;transition:border-color .15s,box-shadow .15s}'
        + 'input.pos-cat-q::placeholder{color:var(--po-muted);opacity:1}'
        + 'input.pos-cat-q:focus{border-color:var(--po-brand);box-shadow:0 0 0 3px var(--po-ring)}'
        + '.pos-cat-kbd{position:absolute;right:10px;top:50%;display:inline-flex;align-items:center;height:18px;margin-top:-9px;padding:0 5px;border:1px solid var(--po-line-hi);border-radius:5px;background:var(--po-sunken);color:var(--po-muted);font:600 10px/1 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;white-space:nowrap;pointer-events:none}'
        + 'button.pos-cat-clear{position:absolute;right:8px;top:50%;display:none;align-items:center;justify-content:center;width:26px;height:26px;margin-top:-13px;padding:0;border:0;border-radius:999px;background:transparent;color:var(--po-muted);cursor:pointer}'
        + 'button.pos-cat-clear:hover{background:var(--po-hover);color:var(--po-ink)}'
        + 'button.pos-cat-clear svg{width:15px;height:15px}'
        + '.pos-cat-search.has-text button.pos-cat-clear{display:inline-flex}'
        + '.pos-cat-search.has-text .pos-cat-kbd{display:none}'

        + '.pos-cat-actions{display:flex;gap:8px;flex-shrink:0}'
        + 'button.pos-cat-action{display:inline-flex;align-items:center;justify-content:center;gap:7px;height:44px;padding:0 14px;border:1px solid var(--po-line-hi);border-radius:10px;background:var(--po-surface);color:var(--po-ink-2);font-size:13px;font-weight:600;line-height:1;white-space:nowrap;cursor:pointer;transition:background-color .15s,border-color .15s,color .15s}'
        + 'button.pos-cat-action:hover{border-color:var(--po-brand-line);background:var(--po-brand-soft);color:var(--po-brand-ink)}'
        + 'button.pos-cat-action:focus-visible{outline:none;box-shadow:0 0 0 3px var(--po-ring)}'
        + 'button.pos-cat-action svg{width:16px;height:16px;flex-shrink:0;color:var(--po-brand)}'

        + '.pos-cat-chips{display:flex;flex-wrap:wrap;gap:6px;flex-shrink:0;max-height:120px;overflow-y:auto;scrollbar-width:thin}'
        + 'button.pos-cat-chip{display:inline-flex;align-items:center;gap:6px;height:36px;flex-shrink:0;padding:0 12px;border:1px solid var(--po-line);border-radius:10px;background:var(--po-surface);color:var(--po-ink-2);font-size:13px;font-weight:600;line-height:1;white-space:nowrap;cursor:pointer;transition:background-color .15s,border-color .15s,color .15s,opacity .15s}'
        + 'button.pos-cat-chip:hover{border-color:var(--po-line-hi);background:var(--po-hover)}'
        + 'button.pos-cat-chip:focus-visible{outline:none;box-shadow:0 0 0 3px var(--po-ring)}'
        + 'button.pos-cat-chip svg{width:15px;height:15px;flex-shrink:0;color:var(--tone,var(--po-muted))}'
        + 'body.dark-mode button.pos-cat-chip svg{color:color-mix(in srgb,var(--tone,#9CA3AF) 60%,#fff)}'
        + 'button.pos-cat-chip small{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:18px;padding:0 5px;border-radius:999px;background:var(--po-hover);color:var(--po-muted);font-size:10.5px;font-weight:700}'
        + 'button.pos-cat-chip.is-on{border-color:var(--po-main);background:var(--po-main);color:#fff}'
        + 'button.pos-cat-chip.is-on svg{color:#fff}'
        + 'button.pos-cat-chip.is-on small{background:rgba(255,255,255,.18);color:#fff}'
        + 'body.dark-mode button.pos-cat-chip.is-on{border-color:#E5E7EB;background:#E5E7EB;color:#111827}'
        + 'body.dark-mode button.pos-cat-chip.is-on svg{color:#111827}'
        + 'body.dark-mode button.pos-cat-chip.is-on small{background:rgba(0,0,0,.1);color:#111827}'
        + '.pos-cat-chips.is-dim button.pos-cat-chip{opacity:.5}'
        // Carril con flechas (opción arrows), como el de categorías del pastel (pos-cake): una sola
        // fila, flechas y orillas que se desvanecen solo del lado donde quedan categorías por ver.
        + '.pos-cat-rail{position:relative;flex-shrink:0}'
        + '.pos-cat-rail.has-prev{--pos-cat-fl:40px}'
        + '.pos-cat-rail.has-next{--pos-cat-fr:40px}'
        + '.pos-cat-rail .pos-cat-chips{flex-wrap:nowrap;max-height:none;padding:2px;overflow-x:auto;overflow-y:hidden;overscroll-behavior-x:contain;scrollbar-width:none;'
        + '-webkit-mask-image:linear-gradient(90deg,transparent 0,#000 var(--pos-cat-fl,0px),#000 calc(100% - var(--pos-cat-fr,0px)),transparent 100%);'
        + 'mask-image:linear-gradient(90deg,transparent 0,#000 var(--pos-cat-fl,0px),#000 calc(100% - var(--pos-cat-fr,0px)),transparent 100%)}'
        + '.pos-cat-rail .pos-cat-chips::-webkit-scrollbar{display:none}'
        + 'button.pos-cat-arrow{position:absolute;top:50%;z-index:2;display:none;align-items:center;justify-content:center;width:28px;height:28px;margin:-14px 0 0;padding:0;border:1px solid var(--po-line-hi);border-radius:999px;background:var(--po-surface);color:var(--po-ink-2);box-shadow:0 1px 3px rgb(0 0 0 / .12);cursor:pointer;transition:border-color .15s,color .15s}'
        + 'button.pos-cat-arrow.is-prev{left:0}'
        + 'button.pos-cat-arrow.is-next{right:0}'
        + '.pos-cat-rail.has-prev button.pos-cat-arrow.is-prev,.pos-cat-rail.has-next button.pos-cat-arrow.is-next{display:inline-flex}'
        + 'button.pos-cat-arrow:hover{border-color:var(--po-brand);color:var(--po-brand-ink)}'
        + 'button.pos-cat-arrow:focus-visible{outline:none;box-shadow:0 0 0 3px var(--po-ring)}'
        + 'button.pos-cat-arrow svg{width:16px;height:16px}'

        + '.pos-cat-scroll{flex:1 1 0%;min-height:0;padding:2px 4px 4px 2px;overflow-y:auto;overscroll-behavior:contain;scrollbar-width:thin}'
        + '.pos-cat-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(148px,1fr));gap:10px}'
        + 'button.pos-cat-card{position:relative;display:flex;flex-direction:column;min-width:0;padding:0;border:1px solid var(--po-line);border-radius:12px;background:var(--po-surface);color:var(--po-ink);text-align:left;overflow:hidden;cursor:pointer;transition:border-color .15s,box-shadow .15s,transform .1s}'
        + 'button.pos-cat-card:hover{border-color:var(--po-line-hi);box-shadow:0 6px 18px -8px rgba(0,0,0,.25)}'
        + 'button.pos-cat-card:active{transform:scale(.985)}'
        + 'button.pos-cat-card:focus-visible{outline:none;border-color:var(--po-brand);box-shadow:0 0 0 3px var(--po-ring)}'
        + 'button.pos-cat-card.is-off{display:none}'
        + '.pos-cat-top{position:relative;display:flex;align-items:center;justify-content:center;height:72px;flex-shrink:0;background:color-mix(in srgb,var(--tone,#9CA3AF) 9%,var(--po-surface))}'
        + 'body.dark-mode .pos-cat-top{background:color-mix(in srgb,var(--tone,#9CA3AF) 16%,var(--po-surface))}'
        + '.pos-cat-top svg{width:26px;height:26px;color:var(--tone,#6B7280)}'
        + 'body.dark-mode .pos-cat-top svg{color:color-mix(in srgb,var(--tone,#9CA3AF) 60%,#fff)}'
        + '.pos-cat-top img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:0;transition:opacity .2s}'
        + '.pos-cat-top img.is-ready{opacity:1}'
        + '.pos-cat-body{display:flex;flex-direction:column;gap:6px;flex:1;min-width:0;padding:8px 10px 10px}'
        + '.pos-cat-name{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;min-height:2.6em;overflow:hidden;font-size:12.5px;font-weight:600;line-height:1.3;color:var(--po-ink)}'
        + '.pos-cat-foot{display:flex;align-items:center;justify-content:space-between;gap:6px;margin-top:auto}'
        + '.pos-cat-foot b{font-size:14px;font-weight:700;font-variant-numeric:tabular-nums;color:var(--po-ink)}'
        + '.pos-cat-add{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;flex-shrink:0;border-radius:999px;background:var(--po-brand-soft);color:var(--po-brand-ink);transition:background-color .15s,color .15s}'
        + '.pos-cat-add svg{width:14px;height:14px}'
        + 'button.pos-cat-card:hover .pos-cat-add{background:var(--po-brand);color:#fff}'
        // Vista previa (opción preview, solo productos con foto). Con mouse el nombre abre la foto:
        // al pasar encima se pinta en morado, sin subrayado. En pantalla táctil no hay «encima»:
        // ahí se deja el dedo sobre la card.
        + '@media (hover:hover) and (pointer:fine){button.pos-cat-card .pos-cat-name.is-link:hover{color:var(--po-brand-ink)}}'
        + 'button.pos-cat-card.has-preview{-webkit-touch-callout:none;-webkit-user-select:none;user-select:none}'
        + '.pos-cat-pv{display:flex;flex-direction:column;padding:1.25rem 1.5rem}'
        + '.pos-cat-pv-img{position:relative;display:flex;align-items:center;justify-content:center;width:100%;aspect-ratio:4/3;border-radius:14px;overflow:hidden;background:color-mix(in srgb,var(--tone,#9CA3AF) 9%,#fff)}'
        + 'body.dark-mode .pos-cat-pv-img{background:color-mix(in srgb,var(--tone,#9CA3AF) 16%,var(--dk-card,#1F2A37))}'
        + '.pos-cat-pv-img svg{width:56px;height:56px;color:var(--tone,#6B7280);opacity:.8}'
        + '.pos-cat-pv-img img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}'

        + '.pos-cat-empty{display:none;flex-direction:column;align-items:center;justify-content:center;gap:4px;padding:48px 16px;text-align:center;color:var(--po-muted)}'
        + '.pos-cat-empty.is-on{display:flex}'
        + '.pos-cat-empty svg{width:28px;height:28px;margin-bottom:6px;opacity:.7}'
        + '.pos-cat-empty-title{font-size:14px;font-weight:600;color:var(--po-ink-2)}'
        + '.pos-cat-empty-text{font-size:12.5px}'

        + '@media (max-width:1023px){'
        + '.pos-cat-chips{flex-wrap:nowrap;max-height:none;padding-bottom:2px;overflow-x:auto;overflow-y:hidden;scrollbar-width:none}'
        + '.pos-cat-chips::-webkit-scrollbar{display:none}'
        + '}'
        + '@media (max-width:639px){'
        + '.pos-cat-kbd{display:none}'
        + '.pos-cat-actions{width:100%}'
        + 'button.pos-cat-action{flex:1;min-width:0;padding:0 10px}'
        + '.pos-cat-grid{grid-template-columns:repeat(auto-fill,minmax(132px,1fr));gap:8px}'
        + '}';

    const style = document.createElement('style');

    style.id          = 'pos-catalog-css';
    style.textContent = css;

    document.head.appendChild(style);
}

// -- Componente --

Templates.prototype.posCatalog = function (options) {
    const defaults = {
        parent:     'root',
        id:         'posCatalog',
        class:      'flex-1 min-h-0 flex flex-col',
        json:       [],
        categories: [],
        actions:    [],
        actionsFirst: false, // true: los botones van antes del buscador (Pedidos: «Pastel personalizado» primero)
        arrows:     false,   // categorías en un carril con flechas (Pedidos); sin él, la fila de siempre
        preview:    false,   // true: la foto en grande desde el nombre (mouse) o dejando el dedo en la card (táctil)
        search:     { placeholder: 'Buscar producto, SKU o código de barras' },
        empty:      { title: 'Sin productos', text: 'Prueba otra búsqueda o categoría.' },
        blank:      { title: 'Sin catálogo', text: 'Usa una línea libre o un pastel personalizado.' },
        onAdd:      () => { }
    };

    const opts  = Object.assign({}, defaults, options);
    const state = { category: '', text: '', words: [] };
    const items = [];
    const mac   = /Mac|iPhone|iPad/.test(navigator.platform || '');

    const plain = (text) => String(text == null ? '' : text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    const icon  = (name) => $('<i>', { 'data-lucide': name, 'aria-hidden': 'true' });

    // Palabras de relleno que no cuentan al buscar: «rol de canela» encuentra «Rol canela».
    const filler = ['de', 'del', 'la', 'las', 'el', 'los', 'con', 'y', 'en', 'a', 'al'];

    // Las palabras de la búsqueda sin relleno; si solo hay relleno, se busca tal cual.
    const wordsOf = (text) => {
        const words = text.split(/\s+/).filter((w) => w !== '' && !filler.includes(w));

        return words.length ? words : (text === '' ? [] : [text]);
    };

    posCatalogCSS();

    const root       = $('<div>', { id: opts.id, class: `pos-cat ${opts.class}` });
    const bar        = $('<div>', { class: 'pos-cat-bar' });
    const search     = $('<div>', { class: 'pos-cat-search' });
    const input      = $('<input>', { id: `${opts.id}Search`, class: 'pos-cat-q', type: 'text', autocomplete: 'off', spellcheck: 'false', enterkeyhint: 'search', placeholder: opts.search.placeholder, 'aria-label': opts.search.placeholder });
    const wipe       = $('<button>', { type: 'button', class: 'pos-cat-clear', 'aria-label': 'Limpiar búsqueda' }).append(icon('x'));
    const actions    = $('<div>', { class: 'pos-cat-actions' });
    const chips      = $('<div>', { id: `${opts.id}Chips`, class: 'pos-cat-chips' });
    const scroll     = $('<div>', { class: 'pos-cat-scroll' });
    const grid       = $('<div>', { id: `${opts.id}Grid`, class: 'pos-cat-grid' });
    const empty      = $('<div>', { id: `${opts.id}Empty`, class: 'pos-cat-empty' });
    const emptyTitle = $('<p>', { class: 'pos-cat-empty-title' });
    const emptyText  = $('<p>', { class: 'pos-cat-empty-text' });

    // Cada palabra escrita tiene que estar en el nombre, SKU o código, en cualquier orden.
    const matches = (item) => {
        if (state.text !== '') return state.words.every((w) => item.words.includes(w));

        return state.category === '' || item.category === state.category;
    };

    const refresh = () => {
        const message = items.length ? opts.empty : opts.blank;
        let shown     = 0;

        items.forEach((item) => {
            const on = matches(item);

            item.el.toggleClass('is-off', !on);

            if (on) shown++;
        });

        search.toggleClass('has-text', state.text !== '');
        chips.toggleClass('is-dim', state.text !== '');
        emptyTitle.text(message.title);
        emptyText.text(message.text);
        empty.toggleClass('is-on', shown === 0);
        scroll.scrollTop(0);
    };

    const setText = (value) => {
        state.text  = plain(value);
        state.words = wordsOf(state.text);
        refresh();
    };

    const clear = () => {
        input.val('');
        setText('');
    };

    const setCategory = (id) => {
        state.category = String(id);

        chips.children().each((i, el) => {
            $(el).toggleClass('is-on', $(el).attr('data-cat') === state.category);
        });

        clear();
    };

    const add = (item) => {
        if (item.el[0].animate) {
            item.el[0].animate([{ transform: 'scale(1)' }, { transform: 'scale(.94)' }, { transform: 'scale(1)' }], { duration: 220, easing: 'ease-out' });
        }

        opts.onAdd(item.data);
    };

    /*  Vista previa del producto (opción preview): la foto en grande en un
        csModal con el nombre de título; el precio va en «Agregar», que hace lo
        mismo que tocar la card. Sin `addable` (desde una partida del ticket,
        que ya está en la venta) solo queda «Cerrar». */
    const preview = (item, addable = true) => {
        const data  = item.data;
        const cat   = opts.categories.find((c) => String(c.id) === item.category);
        const box   = $('<div>', { class: 'pos-cat-pv' });
        const photo = $('<div>', { class: 'pos-cat-pv-img' }).append(icon(data.icon || 'package'));

        if (data.tone) photo[0].style.setProperty('--tone', data.tone);

        if (data.image) {
            const img = $('<img>', { alt: data.name, src: data.image });

            img.on('error', () => {
                if (data.imageFallback && img.attr('src') !== data.imageFallback) return img.attr('src', data.imageFallback);
                img.remove();
            });

            photo.append(img);
        }

        box.append(photo);

        const modal = this.csModal({
            id:         `${opts.id}Preview`,
            title:      data.name,
            subtitle:   cat ? cat.name : '',
            lucideIcon: data.icon || 'image',
            width:      'max-w-md',
            body:       '<div></div>',
            cancelText: 'Cerrar',
            saveText:   addable ? `Agregar · ${data.price}` : false,
            onSave:     (values, close) => {
                close();
                add(item);
            }
        });

        $(`#${modal.body}`).html(box);

        if (window.lucide) lucide.createIcons({ root: box[0] });
    };

    const pick = () => {
        if (state.text === '') return;

        const exact = items.filter((item) => item.codes.includes(state.text));
        const found = exact.length === 1 ? exact : items.filter(matches);

        if (found.length !== 1) return;

        add(found[0]);
        clear();
    };

    const card = (data) => {
        const el   = $('<button>', { type: 'button', class: 'pos-cat-card', 'aria-label': `Agregar ${data.name}` });
        const top  = $('<span>', { class: 'pos-cat-top' }).append(icon(data.icon || 'package'));

        // El nombre se corta con «…» en la card: al pasar el mouse se lee completo.
        // Con .attr(): `title` en las props de jQuery lo toma $.fn.title (popover).
        el.attr('title', data.name);
        const body = $('<span>', { class: 'pos-cat-body' });
        const foot = $('<span>', { class: 'pos-cat-foot' });

        if (data.tone) el[0].style.setProperty('--tone', data.tone);

        if (data.image) {
            const img = $('<img>', { loading: 'lazy', alt: '', src: data.image });

            img.on('load', () => img.addClass('is-ready'));

            img.on('error', () => {
                if (data.imageFallback && img.attr('src') !== data.imageFallback) {
                    img.attr('src', data.imageFallback);
                    return;
                }

                img.remove();
            });

            top.append(img);
        }

        // Con preview y foto, el nombre es el enlace a la vista previa (los eventos, en el
        // forEach de abajo). Sin foto no: la vista previa solo enseñaría el ícono.
        const name = $('<span>', { class: 'pos-cat-name', text: data.name });

        if (opts.preview && data.image) {
            el.addClass('has-preview');
            name.addClass('is-link').attr('title', `${data.name} · ver foto`);
        }

        foot.append($('<b>', { text: data.price }), $('<span>', { class: 'pos-cat-add' }).append(icon('plus')));
        body.append(name, foot);
        el.append(top, body);

        return el;
    };

    const chip = (data) => {
        const el = $('<button>', { type: 'button', class: 'pos-cat-chip', 'data-cat': String(data.id) });

        if (data.tone) el[0].style.setProperty('--tone', data.tone);

        el.append(icon(data.icon || 'tag'), $('<span>', { text: data.name }), $('<small>', { text: String(data.total) }));
        el.on('click', () => setCategory(data.id));

        return el;
    };

    /*  Carril de categorías con flechas, como el del pastel (pos-cake): las
        flechas y las orillas desvanecidas salen solo del lado donde quedan
        categorías por ver; cada flecha avanza 70 % del ancho y la rueda del
        mouse recorre el carril de lado. */
    const rail = (list) => {
        const box    = $('<div>', { class: 'pos-cat-rail' });
        const toPrev = $('<button>', { type: 'button', class: 'pos-cat-arrow is-prev', tabindex: -1, 'aria-label': 'Ver categorías anteriores' }).append(icon('chevron-left'));
        const toNext = $('<button>', { type: 'button', class: 'pos-cat-arrow is-next', tabindex: -1, 'aria-label': 'Ver más categorías' }).append(icon('chevron-right'));
        const el     = list[0];

        const edges = () => {
            const rest = el.scrollWidth - el.clientWidth;

            box.toggleClass('has-prev', el.scrollLeft > 1).toggleClass('has-next', el.scrollLeft < rest - 1);
        };

        list.on('scroll', edges);

        list.on('wheel', (e) => {
            const ev = e.originalEvent;

            if (el.scrollWidth <= el.clientWidth || Math.abs(ev.deltaY) <= Math.abs(ev.deltaX)) return;

            e.preventDefault();
            el.scrollLeft += ev.deltaY;
        });

        toPrev.on('click', () => el.scrollBy({ left: -el.clientWidth * 0.7, behavior: 'smooth' }));
        toNext.on('click', () => el.scrollBy({ left: el.clientWidth * 0.7, behavior: 'smooth' }));

        // Al montarse o cambiar de ancho (ventana, primer acomodo de Tailwind CDN) se recalculan las orillas.
        if (window.ResizeObserver) new ResizeObserver(edges).observe(el);

        return box.append(toPrev, list, toNext);
    };

    opts.json.forEach((data) => {
        const item = {
            data:     data,
            el:       card(data),
            category: String(data.category_id == null ? '' : data.category_id),
            words:    plain([data.name, data.sku, data.barcode].filter(Boolean).join(' ')),
            codes:    [plain(data.sku), plain(data.barcode)].filter(Boolean)
        };

        /*  Vista previa: con mouse, clic en el nombre; con el dedo (o pluma), dejarlo
            medio segundo sobre la card. Un toque normal, el resto de la card y el
            teclado agregan, como siempre. Si el dedo se mueve (desplazarse por el
            catálogo) no cuenta como presionar. */
        let pointer = '';
        let pressed = false;
        let timer   = null;
        let start   = [0, 0];

        const stopPress = () => {
            clearTimeout(timer);
            timer = null;
        };

        if (item.el.hasClass('has-preview')) {
            item.el.on('pointerdown', (e) => {
                const ev = e.originalEvent;

                pointer = ev.pointerType;
                pressed = false;

                if (pointer === 'mouse') return;

                start = [ev.clientX, ev.clientY];
                timer = setTimeout(() => {
                    timer   = null;
                    pressed = true;
                    preview(item);
                }, 500);
            });

            item.el.on('pointermove', (e) => {
                const ev = e.originalEvent;

                if (timer && (Math.abs(ev.clientX - start[0]) > 10 || Math.abs(ev.clientY - start[1]) > 10)) stopPress();
            });

            item.el.on('pointerup pointercancel pointerleave', stopPress);

            // Sin el menú del navegador que sale al dejar el dedo sobre la foto.
            item.el.on('contextmenu', (e) => { if (pointer !== 'mouse') e.preventDefault(); });
        }

        item.el.on('click', (e) => {
            // La vista previa ya se abrió con el dedo: soltarlo no agrega.
            if (pressed) {
                pressed = false;
                return;
            }

            if (pointer === 'mouse' && $(e.target).closest('.pos-cat-name.is-link').length) return preview(item);

            add(item);
        });

        items.push(item);
        grid.append(item.el);
    });

    opts.actions.forEach((action) => {
        const el = $('<button>', { type: 'button', class: 'pos-cat-action' });

        if (action.id) el.attr('id', action.id);

        el.append(icon(action.icon || 'plus'), $('<span>', { text: action.text }));
        el.on('click', () => action.onClick && action.onClick());

        actions.append(el);
    });

    if (opts.categories.length > 1) {
        chips.append(chip({ id: '', name: 'Todos', total: items.length, icon: 'layout-grid' }).addClass('is-on'));

        opts.categories.forEach((category) => chips.append(chip(category)));
    }

    search.append(icon('search'), input, wipe, $('<span>', { class: 'pos-cat-kbd', text: mac ? '⌘ K' : 'Ctrl K' }));
    bar.append(search);

    if (opts.actions.length) opts.actionsFirst ? bar.prepend(actions) : bar.append(actions);

    empty.append(icon(items.length ? 'search' : 'package'), emptyTitle, emptyText);
    scroll.append(grid, empty);
    root.append(bar);

    if (opts.categories.length > 1) root.append(opts.arrows ? rail(chips) : chips);

    root.append(scroll);

    $(`#${opts.parent}`).html(root);

    input.on('input', () => setText(input.val()));

    input.on('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            pick();
            return;
        }

        if (e.key === 'Escape' && input.val() !== '') {
            e.stopPropagation();
            clear();
        }
    });

    wipe.on('click', () => {
        clear();
        input.trigger('focus');
    });

    $(document).off('keydown.posCatalog').on('keydown.posCatalog', (e) => {
        if (!document.getElementById(`${opts.id}Search`)) {
            $(document).off('keydown.posCatalog');
            return;
        }

        if (!(e.ctrlKey || e.metaKey) || String(e.key).toLowerCase() !== 'k') return;
        if (document.querySelector('.cs-modal-bg') || (window.Swal && Swal.isVisible())) return;

        e.preventDefault();
        input.trigger('focus').trigger('select');
    });

    refresh();

    if (window.lucide) lucide.createIcons({ root: root[0] });

    // Para quien pinta el ticket: la vista previa de un producto del catálogo, por su id,
    // sin «Agregar». Devuelve false si el producto no está en el catálogo.
    return {
        preview: (id) => {
            const item = items.find((it) => String(it.data.id) === String(id));

            if (item) preview(item, false);

            return !!item;
        }
    };
};
