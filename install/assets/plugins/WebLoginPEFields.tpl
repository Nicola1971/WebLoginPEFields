//<?php
/**
 * WebLoginPEFields
 *
 * Shows the WebLoginPE custom fields in a new tab of the web user page, where they can be edited
 *
 * @category    plugin
 * @version     1.0.0
 * @license     http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 * @package     evolution
 * @author      Nicola1971
 * @internal    @events OnWUsrFormRender,OnBeforeWUsrFormSave,OnWUsrFormSave
 * @internal    @modx_category Manager and Admin
 * @internal    @properties &tabTitle=Tab title;string;WebLoginPE &customTable=WebLoginPE custom table;string;web_user_attributes_extended &fields=Fields to show, in this order (name or name:Label, comma separated, empty shows all);string; &hideFields=Fields to hide (comma separated);string; &readOnlyFields=Read-only fields (comma separated);string;
 * @internal    @installset base
 * @internal    @disabled 0
 */

require MODX_BASE_PATH . 'assets/plugins/webloginpefields/plugin.webloginpefields.php';
