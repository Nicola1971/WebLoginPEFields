<?php
/**
 * WebLoginPEFields - reads and saves the custom table of WebLoginPE
 *
 * @author  Nicola Lambathakis http://www.tattoocms.it/
 * @license GPL
 */
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true) {
    die('<b>INCLUDE_ORDERING_ERROR</b><br /><br />Please use the EVO Content Manager instead of accessing this file directly.');
}

class WebLoginPEFields
{
    const DEFAULT_TABLE = 'web_user_attributes_extended';

    private $modx;
    private $config;
    private $charset;
    /** quoted name of the custom table, '' if there is none */
    private $table = '';
    /** column => type, max (characters, 0 = no limit), null, default */
    private $columns = array();

    /** the General tab before the user is saved: column => value */
    private static $general = array();

    /**
     * Custom columns that WebLoginPE fills in from the same form field as the standard ones: column => field
     * of the user page. Not gender and country: that page sends another value when they are empty or unknown.
     */
    private $shared = array(
        'username' => 'newusername', 'fullname' => 'fullname', 'email' => 'email', 'phone' => 'phone',
        'mobilephone' => 'mobilephone', 'fax' => 'fax', 'street' => 'street', 'city' => 'city',
        'state' => 'state', 'zip' => 'zip', 'comment' => 'comment',
    );

    public function __construct($modx, array $config)
    {
        $this->modx = $modx;
        $this->config = $config;
        $this->charset = $modx->config['modx_charset'];
        $this->findTable();
    }

    /** the new tab, or '' when WebLoginPE has no custom fields */
    public function render($userId)
    {
        $fields = $this->visibleFields();
        if (!$fields) { // no table, or nothing to show
            return '';
        }
        $lang = $this->lang();
        $row = $userId > 0 ? $this->row($userId) : array();
        // after an error the user page restores what was typed
        $typed = $this->posted('wlpe_field');
        $before = $this->posted('wlpe_before');

        $html = '';
        foreach ($fields as $name => $label) {
            $stored = isset($row[$name]) ? $this->decode($row[$name]) : '';
            $html .= '<tr><th>' . $this->html($label) . ':</th><td>&nbsp;</td><td>';
            if ($this->isReadOnly($name)) {
                $html .= nl2br($this->html($stored));
            } else {
                $value = isset($typed[$name]) ? $typed[$name] : $stored;
                $original = isset($before[$name]) ? $before[$name] : $stored;
                $html .= $this->input($name, $value)
                    . '<input type="hidden" name="wlpe_before[' . $this->html($name) . ']" value="' . $this->html($original) . '" />';
            }
            if (isset($this->shared[$name])) {
                $html .= '<div class="comment">' . $lang['shared'] . '</div>';
            }
            $html .= '</td></tr>';
        }
        $empty = $userId > 0 && !$row ? '<p>' . $lang['no_data'] . '</p>' : '';
        $title = trim($this->config['tabTitle']) !== '' ? trim($this->config['tabTitle']) : 'WebLoginPE';

        return '<div class="tab-page" id="tabWebLoginPE">'
            . '<h2 class="tab">' . $this->html($title) . '</h2>'
            . '<script type="text/javascript">(function () {'
            . 'var page = document.getElementById("tabWebLoginPE"), pane = document.getElementById("webUserPane");'
            // without the groups tab the user page closes the tabs too early
            . 'if (page.parentNode !== pane) { pane.appendChild(page); }'
            . 'tpUser.addTabPage(page);'
            . '})();</script>'
            . $empty
            . '<table border="0" cellspacing="0" cellpadding="3" class="table table--edit table--editUser">' . $html . '</table>'
            . '</div>';
    }

    /**
     * Before the user is saved: keeps the old values of the General tab, that are about to change.
     *
     * @return string message for the first value that does not fit in its column, or ''
     */
    public function validate($userId)
    {
        self::$general = $this->general($userId);
        $labels = $this->visibleFields();
        foreach ($this->changes() as $name => $value) {
            $lang = $this->lang();
            $label = isset($labels[$name]) ? $labels[$name] : $name;
            $max = $this->columns[$name]['max'];
            if ($max > 0 && $this->length($value) > $max) {
                return sprintf($lang['too_long'], $label, $max);
            }
            if ($this->isNumeric($name) && $value !== '' && !is_numeric($value)) {
                return sprintf($lang['not_number'], $label);
            }
        }
        return '';
    }

    public function save($userId)
    {
        $changes = $this->changes();
        if ($userId <= 0 || !$changes) {
            return;
        }
        $db = $this->modx->db;
        $exists = (bool)$this->row($userId);
        if (!$exists) {
            if (implode('', $changes) === '') {
                return;
            }
            // columns that are mandatory and have no default value stop the insert in MySQL strict mode
            foreach ($this->columns as $name => $column) {
                if (!isset($changes[$name]) && !$column['null'] && $column['default'] === null) {
                    $changes[$name] = '';
                }
            }
        }
        $set = array();
        foreach ($changes as $name => $value) {
            $sql = $this->sqlValue($name, $value);
            if ($sql !== null) {
                $set[] = '`' . $name . '` = ' . $sql;
            }
        }
        if (!$set) {
            return;
        }
        if ($exists) {
            $db->query('UPDATE ' . $this->table . ' SET ' . implode(', ', $set) . ' WHERE `internalKey` = ' . (int)$userId);
        } else {
            $db->query('INSERT INTO ' . $this->table . ' SET `internalKey` = ' . (int)$userId . ', ' . implode(', ', $set));
        }
    }

    /**
     * The values to write, as they are stored: only the fields changed in this page, so that
     * the others stay exactly as the user saved them.
     */
    private function changes()
    {
        $changes = array();
        // the page was opened without the tab: nothing to save
        if (!isset($_POST['wlpe_before']) || !is_array($_POST['wlpe_before'])) {
            return $changes;
        }
        $typed = $this->posted('wlpe_field');
        $before = $this->posted('wlpe_before');
        foreach (array_keys($this->visibleFields()) as $name) {
            if ($this->isReadOnly($name) || !isset($typed[$name], $before[$name])) {
                continue;
            }
            if ($this->lines($typed[$name]) !== $this->lines($before[$name])) {
                $changes[$name] = $this->encode($this->trim($typed[$name]));
            }
        }
        // a change in the General tab goes to the copy of WebLoginPE too, unless that was changed as well
        foreach (self::$general as $name => $old) {
            $field = $this->shared[$name];
            if (isset($changes[$name]) || !isset($this->columns[$name]) || !isset($_POST[$field]) || !is_scalar($_POST[$field])) {
                continue;
            }
            $new = $this->decode($_POST[$field]);
            if ($this->lines($new) !== $this->lines($old)) {
                $changes[$name] = $this->encode($this->trim($new));
            }
        }
        return $changes;
    }

    /** the values of the General tab that WebLoginPE has a copy of */
    private function general($userId)
    {
        $row = array();
        if ($userId > 0) {
            $db = $this->modx->db;
            $row = $db->getRow($db->query('SELECT a.*, u.username FROM ' . $this->modx->getFullTableName('web_user_attributes')
                . ' a JOIN ' . $this->modx->getFullTableName('web_users') . ' u ON u.id = a.internalKey WHERE u.id = ' . (int)$userId));
        }
        $values = array();
        foreach (array_keys($this->shared) as $name) {
            $values[$name] = isset($row[$name]) ? $this->decode($row[$name]) : '';
        }
        return $values;
    }

    /** finds the table: WebLoginPE can create it with or without the prefix of the site (&prefixTable) */
    private function findTable()
    {
        $name = trim($this->config['customTable']);
        $name = $name !== '' ? $name : self::DEFAULT_TABLE;
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            return;
        }
        $db = $this->modx->db;
        $prefix = $db->config['table_prefix'];
        foreach (array_unique(array($prefix . $name, $name)) as $table) {
            // the standard tables have an internalKey too, but they are not custom fields
            if (in_array($table, array($prefix . 'web_user_attributes', $prefix . 'user_attributes'), true)) {
                continue;
            }
            if (!$db->getRecordCount($db->query("SHOW TABLES LIKE '" . str_replace('_', '\\_', $table) . "'"))) {
                continue;
            }
            $columns = array();
            $hasKey = false;
            $rs = $db->query('SHOW COLUMNS FROM `' . $table . '`');
            while ($col = $db->getRow($rs)) {
                if (strtolower($col['Field']) === 'internalkey') {
                    $hasKey = true;
                } elseif (strtolower($col['Field']) !== 'id' && strpos($col['Field'], '`') === false) {
                    $columns[$col['Field']] = array(
                        'type'    => strtolower(preg_replace('/\W.*$/s', '', $col['Type'])),
                        'max'     => preg_match('/char\((\d+)\)/i', $col['Type'], $m) ? (int)$m[1] : 0,
                        'null'    => $col['Null'] === 'YES',
                        'default' => $col['Default'],
                    );
                }
            }
            if ($hasKey) {
                $this->table = '`' . $table . '`';
                $this->columns = $columns;
                return;
            }
        }
    }

    /** the fields of the tab: column => label */
    private function visibleFields()
    {
        $chosen = array();
        foreach (explode(',', $this->config['fields']) as $item) {
            $item = array_map('trim', explode(':', $item, 2));
            if ($item[0] !== '') {
                $chosen[$item[0]] = isset($item[1]) && $item[1] !== '' ? $item[1] : $item[0];
            }
        }
        if (!$chosen) {
            foreach (array_keys($this->columns) as $name) {
                $chosen[$name] = $name;
            }
        }
        return array_diff_key(array_intersect_key($chosen, $this->columns), array_flip($this->names('hideFields')));
    }

    private function names($option)
    {
        return array_filter(array_map('trim', explode(',', $this->config[$option])), 'strlen');
    }

    /** dates and other special columns, that WebLoginPE never creates, are only shown */
    private function isReadOnly($name)
    {
        return in_array($name, $this->names('readOnlyFields'), true)
            || !$this->isNumeric($name) && !preg_match('/char|text/', $this->columns[$name]['type']);
    }

    private function isNumeric($name)
    {
        return (bool)preg_match('/int|decimal|float|double/', $this->columns[$name]['type']);
    }

    private function row($userId)
    {
        if ($this->table === '') {
            return array();
        }
        $db = $this->modx->db;
        $row = $db->getRow($db->query('SELECT * FROM ' . $this->table . ' WHERE `internalKey` = ' . (int)$userId . ' LIMIT 1'));
        return $row ? $row : array();
    }

    private function input($name, $value)
    {
        $column = $this->columns[$name];
        $attributes = ' name="wlpe_field[' . $this->html($name) . ']" class="inputBox" onchange="documentDirty=true;"'
            . ($column['max'] > 0 ? ' maxlength="' . $column['max'] . '"' : '');
        if (strpos($column['type'], 'text') !== false || strpos($value, "\n") !== false || $this->length($value) > 100) {
            // the browser drops the first line break of a textarea
            return '<textarea rows="4"' . $attributes . '>' . "\n" . $this->html($value) . '</textarea>';
        }
        return '<input type="text"' . $attributes . ' value="' . $this->html($value) . '" />';
    }

    private function sqlValue($name, $value)
    {
        if ($value === '' && $this->isNumeric($name)) {
            return $this->columns[$name]['null'] ? 'NULL' : '0';
        }
        return "'" . $this->modx->db->escape($value) . "'";
    }

    /** text fields sent by the tab: column => value */
    private function posted($key)
    {
        return isset($_POST[$key]) && is_array($_POST[$key]) ? array_filter($_POST[$key], 'is_string') : array();
    }

    /** WebLoginPE stores some values with HTML entities and others without */
    private function decode($value)
    {
        return html_entity_decode((string)$value, ENT_QUOTES, $this->charset);
    }

    /** the website prints these values as they are: no HTML from here */
    private function encode($value)
    {
        return htmlspecialchars($value, ENT_COMPAT | ENT_SUBSTITUTE, $this->charset);
    }

    private function html($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, $this->charset);
    }

    /** also removes the invisible spaces that come with pasted text */
    private function trim($value)
    {
        $clean = preg_replace('/^[\s\x{00A0}\x{200B}-\x{200F}\x{FEFF}]+|[\s\x{00A0}\x{200B}-\x{200F}\x{FEFF}]+$/u', '', $value);
        return $clean === null ? trim($value) : $clean;
    }

    private function lines($value)
    {
        return str_replace(array("\r\n", "\r"), "\n", (string)$value);
    }

    private function length($value)
    {
        return function_exists('mb_strlen') ? mb_strlen($value, $this->charset) : strlen($value);
    }

    /** the texts of the plugin, in the charset of the manager pages (some old languages of Evo are not in UTF-8) */
    private function lang()
    {
        $path = MODX_BASE_PATH . 'assets/plugins/webloginpefields/lang/';
        $lang = include $path . 'english.inc.php';
        $file = $path . basename($this->modx->config['manager_language']) . '.inc.php';
        if (is_file($file)) {
            $lang = array_merge($lang, include $file);
        }
        $charset = isset($GLOBALS['modx_manager_charset']) ? $GLOBALS['modx_manager_charset'] : '';
        if ($charset !== '' && strtoupper($charset) !== 'UTF-8' && function_exists('iconv')) {
            foreach ($lang as $key => $text) {
                $converted = @iconv('UTF-8', $charset . '//TRANSLIT', $text);
                $lang[$key] = $converted !== false ? $converted : $text;
            }
        }
        return $lang;
    }
}
