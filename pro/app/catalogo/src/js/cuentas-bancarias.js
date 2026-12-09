// -- Pestaña Cuentas bancarias --
// A dónde entra lo cobrado con tarjeta o transferencia. De toda la empresa o de una sucursal; cada una
// pertenece a una o varias formas de pago, y al cobrar en Ventas cada forma ofrece solo sus cuentas.
// Dar de alta, editar, desactivar y borrar: solo con la casilla «Dar de alta cuentas bancarias» (Dueño y Supervisor).
// Borrar es definitivo y solo sin pagos.
// Las globales (bankAccounts, dataInit) y los ayudantes (notify, afterSave, saveFrom) viven en catalogo.js.

class BankAccounts extends Templates {

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'BankAccounts';
        this.tab = 'bankAccounts';
        this.options = null;
    }

    // La página completa se recarga al cambiar de sucursal (App.onBranchChange).
    onBranchChange() {}

    async render() {
        if ($('#filterBarBankAccounts').length) return;

        this.options = await this.formOptions();

        this.layout();
        this.filterBar();
        this.ls();
    }

    layout() {
        $('#container-bankAccounts').html(`
            <div id="filterBarBankAccounts" class="mb-[8px]"></div>
            <div id="containerBankAccounts"></div>
        `);
    }

    filterBar() {
        const can  = !!(this.options && this.options.can);
        const data = [
            {
                opc: 'select',
                id: 'active',
                lbl: 'Estado',
                required: false,
                class: 'col-12 col-lg-2',
                data: dataInit.statusFilter || [],
                onchange: 'bankAccounts.ls()'
            }
        ];

        if (can) {
            data.push({
                opc: 'button',
                id: 'btnNewBankAccount',
                class: 'col-12 col-lg-2',
                text: 'Nueva cuenta',
                onClick: () => this.add()
            });
        }

        this.createfilterBar({
            parent: 'filterBarBankAccounts',
            id: 'fbBankAccounts',
            prefijo: 'bank_',
            coffeesoft: true,
            data
        });

        if (!can) {
            $('#filterBarBankAccounts').append('<p class="cp-pm-nota">Solo el Dueño o el Supervisor dan de alta, editan, desactivan o borran cuentas bancarias.</p>');
        }
    }

    ls() {
        this.createTable({
            parent: 'containerBankAccounts',
            idFilterBar: 'filterBarBankAccounts',
            data: { opc: 'lsBankAccounts' },
            coffeesoft: true,
            conf: { datatable: true, pag: 10 },
            attr: {
                id: 'tbBankAccounts',
                theme: 'light',
                f_size: 12,
                design: 'flowbite',
                striped: true,
                center: [3, 4]
            },
            success: (data) => {
                if (data && data.count !== undefined) this.csTabCount(this.tab, data.count);
            }
        });
    }

    // -- Formulario --

    async formOptions() {
        const options = await useFetch({ url: this._link, data: { opc: 'formOptions' } });

        if (!options || options.status != 200) {
            notify(options);
            return null;
        }

        return options;
    }

    /*  Tres bloques: la cuenta, de quién es (toda la empresa o solo esta
        sucursal) y sus formas de pago: un switch por forma con cuenta
        (tarjeta, transferencia). Al cobrar, cada forma ofrece solo sus cuentas. */
    jsonForm(row) {
        const data    = { bank: '', last4: '', alias: '', scope: 'company', methods: [], ...row };
        const branch  = this.options.branch || 'esta sucursal';
        const methods = this.options.methods || [];
        const half    = 'w-full sm:w-1/2 cp-switch';

        const switches = methods.length
            ? methods.map((m) => ({ id: `method_${m.id}`, lbl: m.valor, tipo: 'switch', class: half, value: data.methods.includes(Number(m.id)) ? 1 : 0 }))
            : [{ id: 'baNoMethods', tipo: 'html', class: 'w-full', html: '<p class="cp-pm-nota">Esta sucursal no tiene formas de pago con tarjeta o transferencia activas (Métodos de pago).</p>' }];

        return [
            this.formSection('baSecCuenta', 'La cuenta'),
            { id: 'bank', lbl: 'Banco', tipo: 'select', required: true, class: 'w-full sm:w-1/2', data: this.options.banks, value: data.bank },
            { id: 'last4', lbl: 'Últimos 4 dígitos', tipo: 'text', required: true, maxlength: 4, ph: '0000', class: 'w-full sm:w-1/2', value: data.last4 },
            { id: 'alias', lbl: 'Nombre o alias (opcional)', tipo: 'text', maxlength: 30, ph: 'Ej.: Terminal MP, Nómina…', class: 'w-full', value: data.alias },
            {
                id: 'scope',
                lbl: 'Es de',
                tipo: 'select',
                empty: false,
                class: 'w-full',
                data: [
                    { id: 'company', valor: 'Toda la empresa (todas las sucursales)' },
                    { id: 'branch', valor: `Solo ${branch}` }
                ],
                value: data.scope
            },

            this.formSection('baSecFormas', 'Formas de pago que entran a esta cuenta'),
            ...switches
        ];
    }

    // Título de sección: un bloque 'html' de csModal, no viaja en los values.
    formSection(id, text) {
        return { id, tipo: 'html', class: 'w-full cp-seccion', html: `<p>${esc(text)}</p>` };
    }

    // Ids de las formas encendidas, separados por coma.
    pickedMethods(values) {
        return (this.options.methods || []).filter((m) => Number(values[`method_${m.id}`]) === 1).map((m) => m.id).join(',');
    }

    add() {
        if (!this.options) return;

        this.csModal({
            id: 'modalBankAccount',
            title: 'Nueva cuenta bancaria',
            subtitle: 'A dónde entra lo cobrado con tarjeta o transferencia',
            lucideIcon: 'landmark',
            json: this.jsonForm({}),
            onSave: (values, close) => this.save('addBankAccount', values, close)
        });

        this.bindDigits();
    }

    async edit(id) {
        if (!this.options) return;

        const response = await useFetch({ url: this._link, data: { opc: 'getBankAccount', id } });

        if (!response || response.status != 200) return notify(response);

        this.csModal({
            id: 'modalBankAccount',
            title: 'Editar cuenta bancaria',
            subtitle: 'Los pagos que ya entraron a ella se ven con los datos nuevos',
            lucideIcon: 'landmark',
            json: this.jsonForm(response.data),
            onSave: (values, close) => this.save('editBankAccount', { ...values, id }, close)
        });

        this.bindDigits();
    }

    // En «Últimos 4 dígitos» solo entran números.
    bindDigits() {
        $('#modalBankAccount').on('input', '#last4', (e) => {
            const clean = String(e.target.value || '').replace(/\D/g, '').slice(0, 4);

            if (clean !== e.target.value) e.target.value = clean;
        });
    }

    // Devuelve el primer problema del formulario, o '' si está bien.
    validate(values) {
        if (!String(values.bank || '').trim()) return 'Elige el banco de la cuenta.';
        if (!/^\d{4}$/.test(String(values.last4 || '').trim())) return 'Deben ser exactamente 4 dígitos.';
        if (!this.pickedMethods(values)) return 'Marca al menos una forma de pago de la cuenta.';

        return '';
    }

    save(opc, values, close) {
        const problem = this.validate(values);

        if (problem) {
            warnBox(problem);
            return;
        }

        const data = {
            opc,
            id: values.id || '',
            bank: values.bank,
            last4: String(values.last4 || '').trim(),
            alias: values.alias || '',
            scope: values.scope,
            methods: this.pickedMethods(values)
        };

        return saveFrom('modalBankAccount', async () => {
            const response = await useFetch({ url: this._link, data });

            if (response && response.status == 200) {
                close();
                afterSave(response, () => this.ls());
            } else {
                notify(response);
            }
        });
    }

    status(id, active) {
        confirmSend(this, {
            title: active ? '¿Activar la cuenta bancaria?' : '¿Desactivar la cuenta bancaria?',
            text: active
                ? 'Volverá a salir en caja para elegir a dónde entra el pago.'
                : 'Ya no saldrá en caja. Los pagos que ya entraron a ella no cambian.',
            danger: !active,
            data: { opc: 'statusBankAccount', id, active },
            done: (response) => afterSave(response, () => this.ls())
        });
    }

    // -- Borrar --
    // Definitivo y solo sin pagos; el servidor lo vuelve a revisar.

    remove(id) {
        confirmSend(this, {
            title: '¿Borrar la cuenta bancaria?',
            text: 'Se borra para siempre, con sus formas de pago. No se puede deshacer.',
            danger: true,
            data: { opc: 'deleteBankAccount', id },
            done: (response) => afterSave(response, () => this.ls())
        });
    }

    // Con pagos no se borra: el bote lo explica y manda a desactivarla.
    cantDelete(payments) {
        const what = Number(payments) === 1 ? '1 pago' : `${Number(payments)} pagos`;

        warnBox(`Esta cuenta ya recibió ${what}: no se puede borrar, solo desactivar.`, 'message');
    }
}
