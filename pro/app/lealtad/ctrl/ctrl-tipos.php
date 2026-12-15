<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

/*  Lealtad › Tipos de tarjeta (seccion lealtad-tipos, tipos.php): los moldes
    (card_template) con que nace una tarjeta en «Nueva tarjeta» de Mis
    tarjetas: nombre, como premia, con que % arranca y su color.

    La logica vive en ctrl-tarjetas.php. Esta clase la hereda sin despacharla
    (LOYALTY_CTRL_LIB) y:
      - cambia PAGE: init y needPoints miran el permiso de Tipos de tarjeta
        (show, create, update), no el de Mis tarjetas;
      - deja pasar solo sus opc: Permission::dispatch despacha los metodos
        publicos que DECLARA la clase. Alta, cambio, estado y borrado son
        protected alla (Mis tarjetas no los despacha); aqui van publicos.
        Lo que no esta en la lista contesta 405. */

define('LOYALTY_CTRL_LIB', true);

require __DIR__ . '/ctrl-tarjetas.php';

class ctrlTemplates extends ctrl {

    const PAGE = 'lealtad-tipos';

    // -- Arranque --

    public function init()               { return parent::init(); }

    // -- Los tipos --

    public function lsCardTemplates()    { return parent::lsCardTemplates(); }
    public function getCardTemplate()    { return parent::getCardTemplate(); }
    public function addCardTemplate()    { return parent::addCardTemplate(); }
    public function editCardTemplate()   { return parent::editCardTemplate(); }
    public function statusCardTemplate() { return parent::statusCardTemplate(); }
    public function deleteCardTemplate() { return parent::deleteCardTemplate(); }
}

Permission::dispatch(new ctrlTemplates(), ctrlTemplates::PAGE);
