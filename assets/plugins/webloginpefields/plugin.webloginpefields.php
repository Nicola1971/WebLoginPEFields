<?php
/**
 * WebLoginPEFields - the WebLoginPE custom fields in the web user page (Evo 1.4.x)
 *
 * @author  Nicola Lambathakis http://www.tattoocms.it/
 * @license GPL
 */
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true) {
    return;
}

require_once MODX_BASE_PATH . 'assets/plugins/webloginpefields/webloginpefields.class.php';

$wlpeFields = new WebLoginPEFields($modx, array(
    'tabTitle'       => isset($tabTitle) ? $tabTitle : '',
    'customTable'    => isset($customTable) ? $customTable : '',
    'fields'         => isset($fields) ? $fields : '',
    'hideFields'     => isset($hideFields) ? $hideFields : '',
    'readOnlyFields' => isset($readOnlyFields) ? $readOnlyFields : '',
));

switch ($modx->event->name) {
    case 'OnWUsrFormRender':
        $modx->event->output($wlpeFields->render(isset($id) ? (int)$id : 0));
        break;

    case 'OnBeforeWUsrFormSave':
        $wlpeError = $wlpeFields->validate(isset($id) ? (int)$id : 0);
        // this function of the save page goes back to the form without losing what was typed
        if ($wlpeError !== '' && function_exists('webAlertAndQuit')) {
            webAlertAndQuit($wlpeError);
        }
        break;

    case 'OnWUsrFormSave':
        $wlpeFields->save(isset($id) ? (int)$id : 0);
        break;
}
