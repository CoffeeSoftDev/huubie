/*
    CoffeeSoft Component: PromoEngine
    La cuenta de las promociones automáticas del POS, en el navegador.

    ES LA MISMA CUENTA que pro/app/order/mdl/mdl-promociones.php (trait
    PromoEngine). Si cambia una regla allá, cambia aquí. La pantalla la usa
    para pintar el ticket mientras se arma; al cobrar manda el servidor: si
    no da lo mismo, addSale responde 409 con las promociones al día.

    Sin jQuery a propósito: la tienda en línea (pedir.js, vanilla) la podrá
    usar igual (fase P6).

    Uso:
      const now   = PromoEngine.clock(opts.clock);            // hora del servidor
      const ctx   = { ...now(), codes: ['BUENFIN'], customer: true, blocked: [] };
      const lines = PromoEngine.applyLines(promos, rows, ctx); // { i: {promotion_id, name, label, amount, ...} }
      const order = PromoEngine.orderBest(promos, base, ctx);  // la de «por monto» o null

    rows: [{ product_id, category_id, price, quantity, blocked }] en el orden
    del ticket; i es su posición.
*/

const PromoEngine = {

    LINE_KINDS: ['percent', 'price', 'nxm', 'nth'],

    // -- Cuentas (centavos enteros, como el servidor) --

    cents(pesos) {
        return Math.floor(Number(pesos) * 100 + 0.5);
    },

    round(value) {
        return Math.floor(value + 0.5 + 1e-9);
    },

    /*  Reloj del servidor: clock = { epoch (ms), offset (minutos al este de
        UTC) }. Devuelve una función que da { date, weekday, time } en la hora
        local del servidor, aunque la PC tenga otra hora o zona. */
    clock(clock) {
        const c     = clock || {};
        const skew  = Number(c.epoch) > 0 ? Number(c.epoch) - Date.now() : 0;
        const shift = Number.isFinite(Number(c.offset)) ? Number(c.offset) : -new Date().getTimezoneOffset();
        const pad   = (n) => String(n).padStart(2, '0');

        return () => {
            const d   = new Date(Date.now() + skew + shift * 60000);
            const day = d.getUTCDay();

            return {
                date:    `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`,
                weekday: day === 0 ? 7 : day,
                time:    `${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}`
            };
        };
    },

    // -- Reglas --

    // ¿Vale ahora? ctx: date, weekday, time + codes, customer, blocked (igual que promoLive).
    live(p, ctx) {
        if (p.exhausted) return false;
        if (p.code && !(ctx.codes || []).includes(p.code)) return false;
        if (p.max_per_customer !== null && p.max_per_customer !== undefined && !ctx.customer) return false;
        if ((ctx.blocked || []).includes(Number(p.id))) return false;
        if (p.start_date && p.start_date > ctx.date) return false;
        if (p.end_date && p.end_date < ctx.date) return false;
        if (!(p.weekdays || []).includes(ctx.weekday)) return false;

        const from = p.start_time || '';
        const to   = p.end_time || '';

        if (!from || !to) return true;

        return from < to ? (ctx.time >= from && ctx.time < to) : (ctx.time >= from || ctx.time < to);
    },

    // ¿Ya no vale hoy pero todavía va a valer? (horario de más tarde). Para «Empieza a las 17:00».
    later(p, ctx) {
        const base = { ...ctx, time: '00:00' };

        if (!p.start_time || !p.end_time) return false;
        if (this.live(p, ctx)) return false;

        return this.live({ ...p, start_time: '', end_time: '' }, base) && ctx.time < p.start_time;
    },

    matches(p, line) {
        if (p.scope === 'all')      return true;
        if (p.scope === 'category') return (p.categories || []).includes(line.category_id);

        return (p.products || []).includes(line.product_id);
    },

    // Lo que baja una promo de renglón en sus candidatos (promoCompute).
    compute(p, cand) {
        const amounts = {};
        const members = [];
        const empty   = { total: 0, amounts: {}, members: [] };

        if (p.kind === 'percent' || p.kind === 'price') {
            const special = this.cents(p.amount);

            cand.forEach((l) => {
                const cut = p.kind === 'percent'
                    ? this.round(l.price * l.qty * p.percent / 100)
                    : (special < l.price ? (l.price - special) * l.qty : 0);

                if (cut <= 0) return;

                amounts[l.i] = cut;
                members.push(l.i);
            });
        } else if (p.kind === 'nxm' || p.kind === 'nth') {
            const n = Number(p.buy_qty);
            const m = Number(p.pay_qty);

            if (n < 2 || (p.kind === 'nxm' && (m < 1 || m >= n))) return empty;

            const units = cand.reduce((s, l) => s + l.qty, 0);

            /*  Grupos completos de N piezas. Bajan las más baratas: gratis (nxm)
                o con su % (nth). Dentro de la promo quedan solo los renglones de
                las piezas de esos grupos (las N × grupos más baratas): la pieza
                que sobra queda libre para otra promo. */
            const groups = Math.floor(units / n);

            let left = p.kind === 'nxm' ? groups * (n - m) : groups;
            let part = groups * n;

            cand.slice().sort((a, b) => (a.price - b.price) || (a.i - b.i)).forEach((l) => {
                if (part <= 0) return;

                members.push(l.i);
                part -= Math.min(l.qty, part);

                if (left <= 0) return;

                const take = Math.min(l.qty, left);
                const cut  = p.kind === 'nxm' ? take * l.price : this.round(take * l.price * p.percent / 100);

                left -= take;

                if (cut > 0) amounts[l.i] = cut;
            });
        }

        // Tope por venta: se reparte en el orden de los renglones.
        if (p.max_discount !== null && p.max_discount !== undefined) {
            let room = this.cents(p.max_discount);

            cand.forEach((l) => {
                if (amounts[l.i] === undefined) return;

                amounts[l.i] = Math.min(amounts[l.i], room);
                room        -= amounts[l.i];
            });
        }

        return { total: Object.values(amounts).reduce((s, v) => s + v, 0), amounts, members };
    },

    // Las promos de renglón sobre la venta (promoApplyLines). Devuelve { i: {...} }.
    applyLines(promos, rows, ctx) {
        const remaining = new Map();

        (rows || []).forEach((l, i) => {
            if (!l || l.blocked || !Number(l.product_id)) return;

            remaining.set(i, {
                i:           i,
                price:       this.cents(l.price),
                qty:         Number(l.quantity) || 0,
                product_id:  Number(l.product_id),
                category_id: Number(l.category_id) || 0
            });
        });

        const live = (promos || []).filter((p) => this.LINE_KINDS.includes(p.kind) && this.live(p, ctx));
        const out  = {};
        const used = new Set();

        while (remaining.size) {
            let best = null;

            live.forEach((p) => {
                if (used.has(p.id)) return;

                const cand = [...remaining.values()].filter((l) => this.matches(p, l));

                if (!cand.length) return;

                const calc = this.compute(p, cand);

                if (calc.total <= 0) return;

                const better = !best
                    || calc.total > best.calc.total
                    || (calc.total === best.calc.total && p.id < best.p.id);

                if (better) best = { p, calc };
            });

            if (!best) break;

            used.add(best.p.id);

            best.calc.members.forEach((i) => {
                const l     = remaining.get(i);
                const gross = l.price * l.qty;
                const cut   = best.calc.amounts[i] || 0;

                out[i] = {
                    promotion_id: best.p.id,
                    name:         best.p.name,
                    label:        best.p.label,
                    stacks_card:  Number(best.p.stacks_card) || 0,
                    amount:       cut / 100,
                    percent:      gross > 0 ? Math.round(cut / gross * 10000) / 100 : 0
                };

                remaining.delete(i);
            });
        }

        return out;
    },

    // La mejor promo por monto (promoOrderBest). null = ninguna.
    orderBest(promos, base, ctx) {
        const cents = this.cents(base);

        let best = null;

        if (cents <= 0) return null;

        (promos || []).forEach((p) => {
            if (p.kind !== 'order' || !this.live(p, ctx)) return;
            if (cents < this.cents(p.min_amount)) return;

            let cut = p.percent > 0 ? this.round(cents * p.percent / 100) : Math.min(this.cents(p.amount), cents);

            if (p.max_discount !== null && p.max_discount !== undefined) cut = Math.min(cut, this.cents(p.max_discount));
            if (cut <= 0) return;

            if (!best || cut > best.cut || (cut === best.cut && p.id < best.p.id)) best = { p, cut };
        });

        if (!best) return null;

        return {
            promotion_id: best.p.id,
            name:         best.p.name,
            label:        best.p.label,
            amount:       best.cut / 100,
            percent:      Math.round(best.cut / cents * 10000) / 100
        };
    },

    // -- Textos --

    // «Lun a vie», «Todos los días», «Sáb y dom», «Lun, mié y vie».
    days(list) {
        const names = ['', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
        const d     = (list || []).map(Number).filter((n) => n >= 1 && n <= 7).sort((a, b) => a - b);

        if (d.length === 7) return 'Todos los días';
        if (!d.length) return 'Ningún día';

        const run = d.every((n, k) => k === 0 || n === d[k - 1] + 1);

        if (run && d.length > 2) return `${names[d[0]]} a ${names[d[d.length - 1]].toLowerCase()}`;

        const parts = d.map((n, k) => (k === 0 ? names[n] : names[n].toLowerCase()));

        return parts.length === 1 ? parts[0] : `${parts.slice(0, -1).join(', ')} y ${parts[parts.length - 1]}`;
    },

    hours(p) {
        const h = (t) => String(t || '').replace(/^0(\d)/, '$1');

        return p.start_time && p.end_time ? `${h(p.start_time)} a ${h(p.end_time)}` : 'Todo el día';
    }
};

// Un const global no cuelga de window: Vender pregunta por window.PromoEngine para saber si se cargó.
if (typeof window !== 'undefined') window.PromoEngine = PromoEngine;
