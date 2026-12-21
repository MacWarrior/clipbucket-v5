<?php

use PHPMailer\PHPMailer\PHPMailer;

class EmailTemplate
{
    private static $tableName = 'email_template';
    private static $tableNameEmail = 'email';
    private static $tableNameEmailHisto = 'email_histo';
    private static $tableNameEmailVariable = 'email_variable';
    private static $tableNameEmailVariableLink = 'email_variable_link';

    private static $fields = [
        'id_email_template',
        'code',
        'is_default',
        'is_deletable',
        'content',
        'disabled'
    ];
    private static $fieldsEmail = [
        'id_email',
        'code',
        'id_email_template',
        'is_deletable',
        'title',
        'content',
        'disabled'
    ];
    private static $fieldsEmailHisto = [
        'id_email_histo',
        'send_date',
        'id_email',
        'userid',
        'email',
        'title',
        'content'
    ];
    private static $fieldsEmailVariable = [
        'id_email_variable',
        'code',
        'type',
        'language_key'
    ];

    public static array $allowedSMTPSecure = [
        PHPMailer::ENCRYPTION_STARTTLS,
        PHPMailer::ENCRYPTION_SMTPS
    ];

    /**
     * @throws Exception
     */
    public static function formatAndValidateTemplateFields(array $fields)
    {
        $supports_plain_text = self::supportsPlainText();
        if (!$supports_plain_text) {
            unset($fields['content_txt']);
        }
        //check code unique
        $existing_code = self::getOneTemplate([
            'code'                  => $fields['code'] ?: false,
            'not_id_email_template' => ($fields['id_email_template'] ?: 0),
            'disabled'              => false
        ]);
        if (!empty($existing_code) && empty($fields['id_email_template'])) {
            e(lang('code_already_exist', [
                $fields['code']
            ]));
            return false;
        }
        if ($supports_plain_text && (isset($fields['content']) || isset($fields['content_txt']))) {
            $contents = [
                'email_content_html' => $fields['content'] ?? '',
                'email_content_txt'  => $fields['content_txt'] ?? ''
            ];
            $has_content = false;
            foreach ($contents as $label => $content) {
                if (trim($content) === '') {
                    continue;
                }
                $has_content = true;
                if (stripos($content, '{{email_content}}') === false) {
                    e(lang('email_content_variable_required', [lang($label), '{{email_content}}']));
                    return false;
                }
            }
            if (!$has_content) {
                e(lang('email_content_required'));
                return false;
            }
        }
        foreach ($fields as $field => &$value) {
            $value = mysql_clean($value);
            switch ($field) {
                case 'is_default':
                case 'is_deletable':
                case 'disabled':
                    $value = (bool)$value;
                    break;
                case 'content':
                    if (!$supports_plain_text && stripos($value, '{{email_content}}') === false) {
                        e(lang('empty_email_content'));
                        return false;
                    }
                    $value = '\'' . mysql_clean($value) . '\'';
                    break;
                case 'content_txt':
                    $value = '\'' . $value . '\'';
                    break;
                case 'code':
                    if (empty($value)) {
                        e(lang('code_cannot_be_empty'));
                        return false;
                    }
                    $value = '\'' . mysql_clean($value) . '\'';
                    break;
                default:
                    break;

            }
        }
        return $fields;
    }

    /**
     * @throws Exception
     */
    public static function formatAndValidateEmailFields(array $fields)
    {
        if (!self::supportsPlainText()) {
            unset($fields['content_txt']);
        }
        //check code unique
        $existing_code = self::getOneEmail([
            'code'         => $fields['code'] ?: '',
            'not_id_email' => ($fields['id_email'] ?: 0),
            'disabled'     => false
        ]);
        if (!empty($existing_code) && empty($fields['id_email'])) {
            e(lang('code_already_exist', [
                $fields['code']
            ]));
            return false;
        }
        $existing_template = self::getOneTemplate([
            'id_email_template' => $fields['id_email_template'],
        ]);
        if (empty($existing_template)) {
            e(lang('template_dont_exist'));
            return false;
        }
//        $extracted_titles_variables = self::getVariablesFromEmail($fields, 'title');
//        $extracted_content_variables = self::getVariablesFromEmail($fields, 'email');
        foreach ($fields as $field => &$value) {
            if ($field === 'content_txt') {
                $value = "'" . mysql_clean($value) . "'";
                continue;
            }
            $value = mysql_clean($value);
            switch ($field) {
                case 'is_deletable':
                case 'disabled':
                    $value = (bool)$value ? 'true' : 'false';
                    break;
                case 'content':
                    $value = '\'' . mysql_clean($value) . '\'';
                    break;
                case 'code':
                case 'title':
                    if (empty($value)) {
                        e(lang($field . '_cannot_be_empty'));
                        return false;
                    }
                    $value = '\'' . mysql_clean($value) . '\'';
                    break;
                default:
                    break;

            }
        }
        return $fields;
    }

    /**
     * @return bool
     */
    public static function supportsPlainText(): bool
    {
        return Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '999');
    }

    private static function updateContentFields(): void
    {
        if (self::supportsPlainText()) {
            self::$fields['content_txt'] = 'content_txt';
            self::$fieldsEmail['content_txt'] = 'content_txt';
        } else {
            unset(self::$fields['content_txt'], self::$fieldsEmail['content_txt']);
        }
    }

    /**
     * @param array $email_template
     * @return bool
     * @throws Exception
     */
    public static function insertEmailTemplate(array $email_template)
    {
        $sql = 'INSERT INTO ' . tbl(self::$tableName) . ' ';
        $fields = [];
        $values = [];
        $email_template = self::formatAndValidateTemplateFields($email_template);
        if ($email_template === false) {
            return false;
        }
        self::updateContentFields();
        foreach (self::$fields as $field) {
            if ($field == 'id_email_template') {
                continue;
            }
            if (isset($email_template[$field])) {
                $fields[] = $field;
                $values[] = $email_template[$field];
            }
        }
        $sql .= ' (' . implode(', ', $fields) . ') VALUES (' . implode(', ', $values) . ') ';
        Clipbucket_db::getInstance()->execute($sql);
        return Clipbucket_db::getInstance()->insert_id();
    }

    /**
     * @param array $email
     * @return bool
     * @throws Exception
     */
    public static function insertEmail(array $email)
    {
        $sql = 'INSERT INTO ' . tbl(self::$tableNameEmail) . ' ';
        $fields = [];
        $values = [];
        $email = self::formatAndValidateEmailFields($email);
        if ($email === false) {
            return false;
        }
        self::updateContentFields();
        foreach (self::$fieldsEmail as $field) {
            if ($field == 'id_email') {
                continue;
            }
            if (isset($email[$field])) {
                $fields[] = $field;
                $values[] = $email[$field];
            }
        }
        $sql .= ' (' . implode(', ', $fields) . ') VALUES (' . implode(', ', $values) . ') ';
        Clipbucket_db::getInstance()->execute($sql);
        return Clipbucket_db::getInstance()->insert_id();
    }

    /**
     * @throws Exception
     */
    public static function updateEmailTemplate(array $email_template)
    {
        $sql = 'UPDATE ' . tbl(self::$tableName) . ' SET ';
        $fields = [];
        $email_template = self::formatAndValidateTemplateFields($email_template);
        if ($email_template === false) {
            return false;
        }
        self::updateContentFields();
        foreach (self::$fields as $field) {
            if( in_array($field, ['id_email_template', 'is_deletable']) ){
                continue;
            }
            if (isset($email_template[$field])) {
                $fields[] = $field . ' = ' . $email_template[$field];
            }
        }
        $sql .= implode(', ', $fields) . ' WHERE id_email_template = ' . (int)$email_template['id_email_template'];
        return Clipbucket_db::getInstance()->execute($sql);
    }

    /**
     * @throws Exception
     */
    public static function updateEmail(array $email): bool
    {
        $sql = 'UPDATE  ' . tbl(self::$tableNameEmail) . ' SET ';
        $fields = [];
        $email = self::formatAndValidateEmailFields($email);
        if ($email === false) {
            return false;
        }
        self::updateContentFields();
        foreach (self::$fieldsEmail as $field) {
            if( in_array($field, ['id_email', 'is_deletable']) ){
                continue;
            }
            if (isset($email[$field])) {
                $fields[] = $field . ' = ' . $email[$field];
            }
        }
        $sql .= implode(', ', $fields) . ' WHERE id_email = ' . (int)$email['id_email'];
        return !empty(Clipbucket_db::getInstance()->execute($sql));
    }

    /**
     * @return array
     */
    private static function getAllTemplateFields(): array
    {
        self::updateContentFields();
        return array_map(function ($field) {
            return self::$tableName . '.' . $field;
        }, self::$fields);
    }

    /**
     * @return array
     */
    private static function getAllEmailFields(): array
    {
        self::updateContentFields();
        return array_map(function ($field) {
            return self::$tableNameEmail . '.' . $field;
        }, self::$fieldsEmail);

    }

    /**
     * @param array $params
     * @return array|mixed
     * @throws Exception
     */
    public static function getAllTemplate(array $params)
    {
        $param_first_only = $params['first_only'] ?? false;
        $param_limit = $params['limit'] ?? false;
        $param_count = $params['count'] ?? false;
        $param_id_email_template = $params['id_email_template'] ?? false;
        $param_not_id_email_template = $params['not_id_email_template'] ?? false;
        $param_code = $params['code'] ?? false;
        $param_disabled = $params['disabled'];
        $param_has_histo = $params['has_histo'] ?? false;
        $param_show_disabled = $params['show_disabled'] ?? false;
        $param_is_default = $params['is_default'] ?? null;

        $conditions = [];
        $join = [];
        $group = [];

        if (!$param_show_disabled) {
            $conditions[] = self::$tableName . '.disabled = FALSE';
        }

        if ($param_id_email_template !== false) {
            $conditions[] = ' ' . self::$tableName . '.id_email_template = ' . (int)$param_id_email_template;
        }
        if ($param_not_id_email_template !== false) {
            $conditions[] = ' ' . self::$tableName . '.id_email_template != ' . (int)$param_not_id_email_template;
        }

        if ($param_code !== false) {
            $conditions[] = ' ' . self::$tableName . '.code LIKE \'%' . mysql_clean($param_code) . '%\'';
        }
        if ($param_disabled !== null) {
            $conditions[] = ' ' . self::$tableName . '.disabled = ' . ($param_disabled ? 'true' : 'false');
        }
        if ($param_is_default !== null) {
            $conditions[] = ' ' . self::$tableName . '.is_default = ' . ($param_is_default ? 'true' : 'false');
        }

        if (!$param_count) {
            $select = self::getAllTemplateFields();
            $join[] = ' LEFT JOIN ' . cb_sql_table(self::$tableNameEmail) . ' ON ' . self::$tableNameEmail . '.id_email_template = ' . self::$tableName . '.id_email_template ';
            $select[] = 'CASE WHEN COUNT(DISTINCT ' . self::$tableNameEmail . '.id_email ) > 0 THEN TRUE ELSE FALSE END as has_email ';
            $group[] = self::$tableName.'.id_email_template';
        } else {
            $select[] = 'COUNT(DISTINCT id_email_template) AS count';
        }

        if ($param_has_histo) {
            $join[] = ' LEFT JOIN ' . cb_sql_table(self::$tableNameEmailHisto) . ' ON ' . self::$tableNameEmailHisto . '.id_email = ' . self::$tableNameEmail . '.id_email ';
            $select[] = 'CASE WHEN COUNT(DISTINCT ' . self::$tableNameEmailHisto . '.id_email_histo ) > 0 THEN TRUE ELSE FALSE END as has_histo ';
        }

        $limit = '';
        if ($param_limit) {
            $limit = ' LIMIT ' . $param_limit;
        }
        $sql = 'SELECT ' . implode(', ', $select) . '
                FROM ' . cb_sql_table(self::$tableName)
            . implode(' ', $join)
            . (empty($conditions) ? '' : ' WHERE ' . implode(' AND ', $conditions))
            . (empty($group) ? '' : ' GROUP BY ' . implode(' , ', $group))
            . $limit;

        $result = Clipbucket_db::getInstance()->_select($sql);
        if ($param_first_only) {
            return $result[0];
        }
        if ($param_count) {
            return $result[0]['count'];
        }
        return empty($result) ? [] : $result;
    }

    /**
     * @param array $params
     * @return array|int|mixed
     * @throws Exception
     */
    public static function getOneTemplate(array $params)
    {
        $params['first_only'] = true;
        return self::getAllTemplate($params);
    }

    /**
     * @param array $params
     * @return array|int|mixed
     * @throws Exception
     */
    public static function getOneEmail(array $params)
    {
        $params['first_only'] = true;
        return self::getAllEmail($params);
    }

    /**
     * @throws Exception
     */
    public static function getAllEmail(array $params)
    {
        $param_first_only = $params['first_only'] ?? false;
        $param_limit = $params['limit'] ?? false;
        $param_count = $params['count'] ?? false;
        $param_id_email = $params['id_email'] ?? false;
        $param_not_id_email = $params['not_id_email'] ?? false;
        $param_code = $params['code'] ?? false;
        $param_disabled = $params['disabled'];
        $param_has_histo = $params['has_histo'] ?? false;
        $param_get_template_content = $params['get_template_content'] ?? false;

        $conditions = [];
        $join = [];
        $group = [];

        $join[] = ' LEFT JOIN ' . cb_sql_table(self::$tableName) . ' ON ' . self::$tableName . '.id_email_template = ' . self::$tableNameEmail . '.id_email_template ';

        if ($param_id_email !== false) {
            $conditions[] = ' ' . self::$tableNameEmail . '.id_email = ' . (int)$param_id_email;
        }
        if ($param_not_id_email !== false) {
            $conditions[] = ' ' . self::$tableNameEmail . '.id_email != ' . (int)$param_not_id_email;
        }

        if ($param_code !== false) {
            $conditions[] = ' ' . self::$tableNameEmail . '.code LIKE \'%' . mysql_clean($param_code) . '%\'';
        }
        if ($param_disabled !== null) {
            $conditions[] = ' ' . self::$tableNameEmail . '.disabled = ' . ($param_disabled ? 'true' : 'false');
        }
        if (!$param_count) {
            $select = self::getAllEmailFields();
            $select[] = self::$tableName . '.code as template_code';
            $group[] = self::$tableNameEmail . '.id_email';
            if ($param_get_template_content) {
                $select[] = self::$tableName . '.content as template_content';
                if (self::supportsPlainText()) {
                    $select[] = self::$tableName . '.content_txt as template_content_txt';
                }
            }
        } else {
            $select[] = 'COUNT(DISTINCT ' . self::$tableNameEmail . '.id_email) AS count';
        }

        if ($param_has_histo) {
            $join[] = ' LEFT JOIN ' . cb_sql_table(self::$tableNameEmailHisto) . ' ON ' . self::$tableNameEmailHisto . '.id_email = ' . self::$tableNameEmail . '.id_email ';
            $select[] = 'CASE WHEN COUNT(DISTINCT ' . self::$tableNameEmailHisto . '.id_email_histo ) > 0 THEN TRUE ELSE FALSE END as has_histo ';
        }

        $limit = '';
        if ($param_limit) {
            $limit = ' LIMIT ' . $param_limit;
        }
        $sql = 'SELECT ' . implode(', ', $select) . '
                FROM ' . cb_sql_table(self::$tableNameEmail)
            . implode(' ', $join)
            . (empty($conditions) ? '' : ' WHERE ' . implode(' AND ', $conditions))
            . (empty($group) ? '' : ' GROUP BY ' . implode(', ', $group))
            . $limit;

        $result = Clipbucket_db::getInstance()->_select($sql);
        if ($param_first_only) {
            return $result[0];
        }
        if ($param_count) {
            return $result[0]['count'];
        }
        return empty($result) ? [] : $result;
    }

    /**
     * @param $type
     * @param array $params
     * @return bool
     * @throws Exception
     */
    public static function assignListEmailTemplate($type, $params = []): bool
    {
        switch ($type) {
            case 'email_template':
                $function = 'getAllTemplate';
                $variable = 'email_templates';
                break;
            case 'email':
                $function = 'getAllEmail';
                $variable = 'emails';
                break;
            default:
                e(lang('error'));
                return false;
        }
        // Creating Limit
        $page = mysql_clean($_GET['page']);
        $get_limit = create_query_limit($page, config('admin_pages'));

        $params['limit'] = $get_limit;

        $list = EmailTemplate::$function($params);
        $params['count'] = true;
        unset($params['limit']);
        unset($params['order']);
        $total_rows = EmailTemplate::$function($params);

        $total_pages = count_pages($total_rows, config('admin_pages'));
        pages::getInstance()->paginate($total_pages, $page);
        assign($variable, $list);
        if (!empty($_POST['search'])) {
            assign('search', $_POST['search']);
        }
        return true;
    }

    /**
     * Make Language Default
     *
     * @param $id_email_template
     * @param bool $change_all
     * @throws Exception
     */
    public static function makeDefault($id_email_template, bool $change_all = false): void
    {
        $template = self::getOneTemplate(['id_email_template' => $id_email_template ?: 0]);
        if ($template) {
            Clipbucket_db::getInstance()->update(tbl(self::$tableName), ['is_default'], [0], ' is_default = 1 ');
            Clipbucket_db::getInstance()->update(tbl(self::$tableName), ['is_default'], [1], ' id_email_template = ' . (int)$id_email_template);
            e(lang('template_set_default', [$template['code']]), 'm');

            if ($change_all) {
                Clipbucket_db::getInstance()->update(tbl(self::$tableNameEmail), ['id_email_template'], [(int)$id_email_template], ' 1 ');
            }
        }
    }

    /**
     * @param int $id_email_template
     * @return bool
     * @throws Exception
     */
    public static function deleteTemplate(int $id_email_template): bool
    {
        $template = self::getOneTemplate([
            'id_email_template' => $id_email_template,
            'has_histo'         => true
        ]);
        if (empty($template)) {
            e(lang('template_dont_exist'));
            return false;
        }
        if ($template['has_histo']) {
            self::updateEmailTemplate([
                'id_email_template' => $id_email_template,
                'disabled'          => true
            ]);
        } else {
            Clipbucket_db::getInstance()->delete(tbl(self::$tableName), ['id_email_template'], [$id_email_template]);
        }
        return true;
    }

    /**
     * @param int $id_email
     * @return bool
     * @throws Exception
     */
    public static function deleteEmail(int $id_email): bool
    {
        $email = self::getOneEmail([
            'id_email'  => $id_email,
            'has_histo' => true
        ]);
        if (empty($email)) {
            e(lang('template_dont_exist'));
            return false;
        }
        if ($email['has_histo']) {
            self::updateEmail([
                'id_email' => $id_email,
                'disabled' => true
            ]);
        } else {
            Clipbucket_db::getInstance()->delete(tbl(self::$tableNameEmailVariableLink), ['id_email'], [$id_email]);
            Clipbucket_db::getInstance()->delete(tbl(self::$tableNameEmail), ['id_email'], [$id_email]);
        }
        return true;
    }

    /**
     * @throws Exception
     */
    public static function getVariablesFromEmail(int $id_email)
    {
        if (empty($id_email)) {
            return false;
        }
        $conditions = [];
        $conditions[] = ' type = \'email\'';
        $conditions[] = ' ' . self::$tableNameEmailVariableLink . '.id_email = ' . (int)$id_email;

        $sql = 'SELECT * FROM ' . cb_sql_table(self::$tableNameEmailVariable)
            . ' INNER JOIN ' . cb_sql_table(self::$tableNameEmailVariableLink) . ' ON ' . self::$tableNameEmailVariableLink . '.id_email_variable = ' . self::$tableNameEmailVariable . '.id_email_variable'
            . ' WHERE ' . implode(' AND ', $conditions);
        $result = Clipbucket_db::getInstance()->_select($sql);
        return empty($result) ? [] : $result;
    }

    /**
     * @throws Exception
     */
    public static function getGlobalVariables($with_values = false): array
    {
        $sql = 'SELECT * FROM ' . cb_sql_table(self::$tableNameEmailVariable)
            . ' WHERE type = \'global\'';
        $result = Clipbucket_db::getInstance()->_select($sql);
        if ($with_values) {
            foreach ($result as &$item) {
                if ($item['type'] == 'global') {
                    $item['value'] = self::getGlobalVariablesArray()[$item['code']];
                }
            }
        }
        return empty($result) ? [] : $result;
    }

    /**
     * @param string $string
     * @param array $variables
     * @param bool $plain_text
     * @return string
     * @throws Exception
     */
    public static function fillVariable(string $string, array $variables, bool $plain_text = false): string
    {
        foreach ($variables as $key => $variable) {
            if (empty($variable)) {
                unset($variables[$key]);
            }
        }
        $variables = array_merge(self::getGlobalVariablesArray(), $variables);
        foreach ($variables as $name => $value) {
            if( $name != 'email_content' ){
                $value = $plain_text ? self::getPlainTextVariable((string)$value) : display_clean($value);
            }
            $string = str_replace('{{' . $name . '}}', $value, $string);
        }
        return $string;
    }

    private static function getPlainTextVariable(string $value): string
    {
        if (!preg_match('/<\/?(?:a|b|blockquote|br|code|div|em|h[1-6]|hr|i|img|li|ol|p|pre|small|span|strong|table|td|tr|u|ul)\b(?=[\s\/>])/i', $value)) {
            return $value;
        }

        $mail = new PHPMailer();
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        // Keep the href before html2text() drops the link markup.
        $value = preg_replace_callback(
            '~<a\b(?=[\s>])((?:"[^"]*"|\x27[^\x27]*\x27|[^>"\x27])*)>(.*?)</a\s*>~is',
            static function (array $link): string {
                if (!preg_match('~(?:^|\s)href\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>"\x27]+))~i', $link[1], $href, PREG_UNMATCHED_AS_NULL)) {
                    return $link[2];
                }
                $url = $href[1] ?? $href[2] ?? $href[3];
                return $link[2] . ($url === '' ? '' : ' (' . $url . ')');
            },
            $value
        );

        return $mail->html2text(preg_replace('~<br\s*/?>~i', "\n", $value));
    }

    /**
     * @param string $subject
     * @param string $content
     * @param array|string $to
     * @param string $sender_email
     * @param string $sender_name
     * @param string $content_txt
     * @return array|string|string[]|true
     * @throws \PHPMailer\PHPMailer\Exception
     * @throws Exception
     */
    public static function send(string $subject, string $content, $to, $sender_email = '', $sender_name = '', string $content_txt = '')
    {
        if( config('disable_email') == 'yes' ){
            return true;
        }
        if (empty(trim($sender_email))) {
            $sender_email = config('email_sender_address');
            if (empty($sender_email)) {
                $sender_email = 'no-reply@' . $_SERVER['HTTP_HOST'];
            }
        }
        if (empty(trim($sender_name))) {
            $sender_name = config('email_sender_name');
            if (empty($sender_name)) {
                $sender_email = 'no-reply';
            }
        }
        $mail = new class extends PHPMailer {
            public function alternativeExists(): bool
            {
                // PHPMailer's empty() also discards the valid text "0".
                return $this->AltBody !== '';
            }
        };
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        if (!Email::isValid($sender_email)) {
            return lang('invalid_email_sender');
        }
        $mail->setFrom($sender_email, $sender_name, false);
        $mail->addReplyTo($sender_email, $sender_name);

        $mail->Subject = $subject;
        $has_html = trim($content) !== '';
        $has_text = trim($content_txt) !== '';
        if ($has_html) {
            $mail->msgHTML($content, '', $has_text ? static fn(): string => $content_txt : false);
        } else {
            $mail->isHTML(false);
            $mail->Body = $has_text ? $content_txt : '';
        }
        // PHPMailer also considers the valid body "0" empty.
        $mail->AllowEmpty = $mail->Body === '0';
        if (config('mail_type') == 'smtp') {
            $mail->isSMTP();
            $mail->Host = config('smtp_host');
            $mail->Port = config('smtp_port');

            if (config('smtp_auth') == 'yes') {
                $mail->SMTPAuth = true;
                $mail->Username = config('smtp_user');
                $mail->Password = config('smtp_pass');
                $mail->SMTPSecure = (config('smtp_secure') ?: false);
            }
        }
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => true
            ]
        ];

        if (is_array($to) && empty($to['name'])) {
            foreach ($to as $email) {
                if (Email::isValid($email)) {
                    self::addAddressAndNameIfExist($mail, $email);
                } else {
                    return lang('invalid_email_recipient');
                }
            }
        } else {
            $to_email = is_array($to) ? $to['mail'] : $to;
            if (Email::isValid($to_email)) {
                self::addAddressAndNameIfExist($mail, $to);
            } else {
                return lang('invalid_email_recipient');
            }
        }
        try{
            if( $mail->send() === true ){
                return true;
            }
            return $mail->ErrorInfo;
        }
        catch(Exception $e){
            return $mail->ErrorInfo;
        }
    }

    /**
     * @param PHPMailer $mail
     * @param array|string $to
     * @return void
     * @throws \PHPMailer\PHPMailer\Exception
     */
    private static function addAddressAndNameIfExist(PHPMailer &$mail, $to): void
    {
        if (is_array($to)) {
            $mail->addAddress($to['mail'], $to['name']);
        } else {
            $mail->addAddress($to);
        }
    }

    /**
     * @param $id_email
     * @param $id_user
     * @param $to
     * @param $title
     * @param $content
     * @return bool
     * @throws Exception
     */
    public static function saveEmailHisto($id_email, $id_user, $to, $title, $content): bool
    {
        $fields = [
            'id_email',
            'send_date',
            'title',
            'content'
        ];
        $values = [
            $id_email,
            'NOW()',
            $title,
            $content
        ];

        if (!empty($id_user)) {
            $fields[] = 'userid';
            $values[] = $id_user;
        } elseif (!empty($to)) {
            $fields[] = 'email';
            $values[] = $to;
        } else {
            e(lang('missing_recipient'));
            return false;
        }

        return (bool) Clipbucket_db::getInstance()->insert(tbl(self::$tableNameEmailHisto), $fields, $values);
    }

    /**
     * @return array
     * @throws Exception
     */
    private static function getGlobalVariablesArray(): array
    {
        return [
            'baseurl' => DirPath::getUrl('root'),
            'login_link' => cblink(['name' => 'login']),
            'date_year' => cbdate('Y'),
            'date_time' => now(),
            'website_title' => config('site_title'),
            'logo_url' => get_website_logo_path(),
            'favicon_url' => get_website_favicon_path()
        ];
    }

    /**
     * @param $content
     * @param array $variables
     * @return string
     * @throws Exception
     */
    public static function getRenderedContent($content, array $variables = []): string
    {
        return self::fillVariable(trim(stripcslashes($content)), $variables);
    }

    /**
     * @param string $template
     * @param string $body
     * @param array $variables
     * @param bool $plain_text
     * @return string
     * @throws Exception
     */
    public static function renderEmailContent(string $template, string $body, array $variables = [], bool $plain_text = false): string
    {
        unset($variables['email_content']);
        $body = self::fillVariable($body, $variables, $plain_text);
        if (trim($template) === '') {
            return $body;
        }

        $template = self::fillVariable($template, $variables, $plain_text);
        return str_ireplace('{{email_content}}', $body, $template);
    }

    /**
     * @param int $id_email_template
     * @param $content
     * @param bool $plain_text
     * @return string
     * @throws Exception
     */
    public static function getRenderedEmail(int $id_email_template, $content, bool $plain_text = false): string
    {
        $template = self::getOneTemplate(['id_email_template' => $id_email_template]);
        $template_content = stripcslashes($template['content'] ?? '');
        if ($plain_text && self::supportsPlainText()) {
            $template_content = $template['content_txt'] ?? '';
        }
        return self::renderEmailContent($template_content, (string)$content, [], $plain_text);
    }

    /**
     * @param $code_email
     * @param $to
     * @param $variables
     * @param string $from
     * @param string $from_name
     * @param bool $display_error
     * @return bool
     * @throws \PHPMailer\PHPMailer\Exception
     * @throws Exception
     */
    public static function sendMail($code_email, $to, $variables = [], $from = '', $from_name = '', $display_error = false): bool
    {
        if (empty($to)) {
            e(lang('missing_recipient'));
            return false;
        }
        $email = self::getOneEmail([
            'code'                 => $code_email,
            'get_template_content' => true
        ]);
        if (empty($email)) {
            e(lang('unknown_email'));
        }
        if (is_numeric($to)) {
            //if $to = userid => get email + username
            //add in $variables if user_username is empty
            $user = User::getInstance()->getOne(['userid' => $to]);
            $to = [
                'mail' => $user['email'],
                'name' => $user['username']
            ];
            if (empty($variables['user_username'])) {
                $variables['user_username'] = $user['username'];
            }
            if (empty($variables['user_email'])) {
                $variables['user_email'] = $user['email'];
            }
            if (empty($variables['user_avatar'])) {
                $variables['user_avatar'] = $user['avatar_url'];
            }
        }

        $title = self::fillVariable($email['title'], $variables);
        $content = self::renderEmailContent(
            stripcslashes($email['template_content'] ?? ''),
            stripcslashes($email['content'] ?? ''),
            $variables
        );
        $content_txt = '';
        if (self::supportsPlainText()) {
            $content_txt = self::renderEmailContent($email['template_content_txt'] ?? '', $email['content_txt'] ?? '', $variables, true);
        }

        $history_content = trim($content) !== '' ? $content : $content_txt;
        //send emails
        if (is_array($to) && !isset($to['mail'])) {
            $result = self::send($title, $content, $to, $from, $from_name, $content_txt);
            if ($result === true) {
                foreach ($to as $email_address) {
                    self::saveEmailHisto($email['id_email'], null, $email_address, $title, $history_content);
                }
            }
        } else {
            $result = self::send($title, $content, $to, $from, $from_name, $content_txt);
            if ($result === true) {
                self::saveEmailHisto($email['id_email'], $user['userid'] ?? null, $to['mail'] ?? $to, $title, $history_content);
            }
        }
        if ($result !== true) {
            if ($display_error) {
                e(lang('error_mail', [$result]));
            } else {
                DiscordLog::getInstance()->error(lang('error_mail', [$result]));
            }
            return false;
        }
        return true;
    }

    /**
     * @return array|int|mixed
     * @throws Exception
     */
    public static function getDefault()
    {
        return self::getOneTemplate([
            'is_default'=>true
        ]);
    }

    /**
     * @return int
     * @throws Exception
     */
    public static function getDefaultId(): int
    {
        return self::getDefault()['id_email_template'] ?? 0;
    }

    /**
     * @return HTMLPurifier
     */
    private static function getHTMLPurifierConfig()
    {
        $config = HTMLPurifier_Config::createDefault();
        // Encodage
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
        $config->set('CSS.Proprietary', true);
        $config->set('HTML.DefinitionID', 'email_templates');
        $config->set('HTML.DefinitionRev', 2);
        $config->set('HTML.AllowedElements', [
            'div', 'span', 'p', 'br', 'hr',
            'b', 'strong', 'i', 'em', 'u',
            'h1', 'h2', 'h3',
            'ul', 'ol', 'li',
            'table', 'tbody', 'thead', 'tfoot',
            'tr', 'td', 'th',
            'a', 'img',
        ]);

        $config->set('HTML.AllowedAttributes', [
            '*.style',
            '*.class',
            '*.align',
            '*.width',
            '*.height',
            'table.cellpadding',
            'table.cellspacing',
            'table.border',
            'table.bgcolor',
            'tr.bgcolor',
            'td.bgcolor',
            'td.colspan',
            'td.rowspan',
            'td.valign',
            'th.bgcolor',
            'th.colspan',
            'th.rowspan',
            'th.valign',
            'a.href',
            'a.title',
            'a.target',
            'img.src',
            'img.alt',
            'img.title',
        ]);

        // CSS nécessaire aux emails HTML
        $config->set('CSS.AllowedProperties', [
            'color',
            'background',
            'background-color',
            'font-family',
            'font-size',
            'font-weight',
            'font-style',
            'line-height',
            'text-align',
            'text-decoration',
            'vertical-align',
            'width',
            'height',
            'min-width',
            'max-width',
            'min-height',
            'max-height',
            'margin',
            'margin-top',
            'margin-right',
            'margin-bottom',
            'margin-left',
            'padding',
            'padding-top',
            'padding-right',
            'padding-bottom',
            'padding-left',
            'border',
            'border-width',
            'border-style',
            'border-color',
            'border-collapse',
            'border-radius',
        ]);

        // Autoriser les URL HTTP(S), ainsi que mailto pour les liens
        $config->set('URI.AllowedSchemes', [
            'http'   => true,
            'https'  => true,
            'mailto' => true,
        ]);

        // Autoriser les images HTTP
        $config->set('URI.DisableExternalResources', false);
        $config->set('URI.DisableResources', false);

        return new HTMLPurifier($config);
    }

    /**
     * @param $content
     * @return string
     */
    public static function purify($content): string
    {
        $purify = self::getHTMLPurifierConfig();
        return $purify->purify($content);
    }
}
