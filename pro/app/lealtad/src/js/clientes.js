/*  Lealtad › Clientes (sección lealtad-clientes).

    Las tarjetas que tienen tus clientes: arriba el resumen del mes y, abajo,
    la lista del plástico (número, titular y, si se quiere, un cliente dueño)
    con sus filtros. El ojo de una fila abre su ficha; de ahí se edita, se
    manda la tarjeta digital o se cambia el cumpleaños.

    Antes era la parte de abajo de Tarjetas (hoy «Mis tarjetas», solo los
    tipos). Su código sigue en la clase Loyalty de tarjetas.js, que esta página
    carga antes como librería (allá el arranque se salta si existe
    LoyaltyClientsPage). Aquí solo se arma la página y se apunta al ctrl de la
    sección (ctrl-clientes.php, que deja pasar solo las opc de la lista).

    «Ver clientes» de un tipo en Mis tarjetas llega con ?tipo=<id>: la lista
    arranca filtrada por ese tipo y «Nueva tarjeta» lo trae elegido. */

const CLIENTS_API = 'ctrl/ctrl-clientes.php';

$(async () => {
    dataInit = (await useFetch({ url: CLIENTS_API, data: { opc: 'init' } })) || {};

    loyalty = new LoyaltyClientsPage(CLIENTS_API, 'root');
    loyalty.init();
});

class LoyaltyClientsPage extends Loyalty {

    // -- Initial --

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'LoyaltyClients';

        const tipo = new URLSearchParams(location.search).get('tipo');

        if (/^\d+$/.test(tipo || '')) this.cardType = tipo;
    }

    // -- Interface --

    render() {
        this.layout();
        this.header();

        if (dataInit.status != 200) return this.blocked(dataInit.message || 'No se pudo cargar Clientes. Recarga la página.');

        if (!this.allow('show')) return this.blocked('Tu rol no tiene permiso para ver las tarjetas de los clientes en esta sucursal.');

        this.cardsBox();
        this.filterCards();
        this.lsCards();
        this.lsSummary();
    }

    pageTitle() {
        return 'Clientes';
    }

    // «Dar de alta cliente» y «Nueva tarjeta» (con el tipo del filtro ya elegido, si hay uno).
    headerButtons() {
        if (!this.allow('create')) return [];

        return [
            { opc: 'button', id: 'btnLoyNewCustomer', class: 'col-auto', text: 'Dar de alta cliente', icon: 'icon-user-add', color_btn: 'outline', onClick: () => this.addCustomer() },
            { opc: 'button', id: 'btnNewCard', class: 'col-auto', text: 'Nueva tarjeta', icon: 'icon-plus', color_btn: 'primary', onClick: () => this.addCard(this.cardType !== 'all' ? this.cardType : 0) }
        ];
    }

    // La lista en una tarjeta del tablero, con su cuenta a la derecha. Los filtros van fuera de la tabla: createCoffeeTable3 la reescribe y el buscador perdería el foco.
    cardsBox() {
        $(`#body${this.PROJECT_NAME}`).empty().append(
            $('<div>', { id: `board${this.PROJECT_NAME}`, class: 'loy-board is-cards' }).append(
                $('<section>', { id: 'lbCards', class: 'loy-bx is-list', style: '--i:1' }).append(
                    this.boxHead('credit-card', 'Tarjetas de tus clientes', ['', '']),
                    $('<div>', { id: 'filterLoyCards', class: 'w-full mb-[14px]' }),
                    $('<div>', { id: 'tableLoyCards', class: 'w-full' })
                )
            )
        );
    }

    // -- Complements --

    // Un cambio en una tarjeta se ve en la lista y en el resumen.
    reload() {
        this.lsCards();
        this.lsSummary();
    }

    // Sin un tipo activo no hay qué darle a la tarjeta: los tipos se crean en Mis tarjetas (?nuevo=1 abre «Nuevo tipo»).
    async needType() {
        const create = (dataInit.types || []).includes('create');
        const r      = await alert({
            icon:     'info',
            title:    'Primero crea un tipo de tarjeta',
            text:     create ? 'El tipo dice qué da la tarjeta: descuento, puntos, sellos o niveles. Se crea en Lealtad › Mis tarjetas.' : 'Aún no hay un tipo de tarjeta activo. Pide a quien administra las tarjetas que cree uno en Lealtad › Mis tarjetas.',
            btn1:     true,
            btn1Text: create ? 'Crear tipo' : 'Entendido',
            btn2:     create,
            btn2Text: 'Ahora no'
        });

        if (create && r && r.isConfirmed) location.href = 'tarjetas.php?nuevo=1';
    }
}
