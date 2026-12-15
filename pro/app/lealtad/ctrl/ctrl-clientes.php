<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

/*  Lealtad › Clientes (seccion lealtad-clientes, clientes.php): la lista de
    tarjetas de los clientes, su ficha, la tarjeta digital y el resumen.

    Antes era la parte de abajo de Tarjetas y su logica sigue en
    ctrl-tarjetas.php. Esta clase la hereda sin despacharla (LOYALTY_CTRL_LIB) y:
      - cambia PAGE: init y needPoints miran el permiso de Clientes (show,
        create, update), no el de Mis tarjetas;
      - deja pasar solo sus opc: Permission::dispatch despacha los metodos
        publicos que DECLARA la clase, asi que cada opc va aqui como un puente
        a la de Tarjetas. Lo que no esta en la lista contesta 405.
    Los tipos de tarjeta se crean y se editan en Mis tarjetas (ctrl-tarjetas). */

define('LOYALTY_CTRL_LIB', true);

require __DIR__ . '/ctrl-tarjetas.php';

class ctrlClients extends ctrl {

    const PAGE = 'lealtad-clientes';

    // -- Arranque y resumen --

    public function init()             { return parent::init(); }
    public function getSummary()       { return parent::getSummary(); }

    // -- La lista y una tarjeta --

    public function lsCards()          { return parent::lsCards(); }
    public function getCard()          { return parent::getCard(); }
    public function addCard()          { return parent::addCard(); }
    public function editCard()         { return parent::editCard(); }
    public function statusCard()       { return parent::statusCard(); }
    public function addCustomer()      { return parent::addCustomer(); }

    // -- La ficha --

    public function getCardDetail()    { return parent::getCardDetail(); }
    public function setBirthday()      { return parent::setBirthday(); }

    // -- Tarjeta digital --

    public function getCardLink()      { return parent::getCardLink(); }
    public function newCardLink()      { return parent::newCardLink(); }
    public function sendCardWhatsApp() { return parent::sendCardWhatsApp(); }
}

Permission::dispatch(new ctrlClients(), ctrlClients::PAGE);
