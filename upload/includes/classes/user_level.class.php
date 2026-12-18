<?php

class UserLevel
{
    private static $user_permissions = [];
    private static $user_permission_types = [];

    private static $tableName = 'user_levels';
    private static $tableNamePermission = 'user_levels_permissions';
    private static $tableNamePermissionValue = 'user_levels_permissions_values';
    public static $admin_user_level_id = 1;

    private static $fields = [
        'user_level_id',
        'user_level_active',
        'user_level_name',
        'user_level_is_default',
        'user_level_is_origin'
    ];
    private static $fieldsPermission = [
        'id_user_levels_permission',
        'id_user_permission_types',
        'permission_name',
        'permission_description'
    ];
    private static $fieldsPermissionValue = [
        'user_level_id',
        'id_user_levels_permission',
        'permission_value',
    ];

    /**
     * @param int $user_level_id
     * @return array|false|mixed
     * @throws Exception
     */
    public static function getPermissions($user_level_id = 4)
    {
        $user_level_id = empty($user_level_id) ? 4 : $user_level_id;
        if (empty(self::$user_permissions[$user_level_id])) {
            if (Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.1', '199')) {
                $permissions = self::getAllPermissions(['user_level_id' => $user_level_id]);
                self::$user_permissions[$user_level_id] = array_combine(array_column($permissions, 'permission_name'), $permissions);
            } else {
                $result = Clipbucket_db::getInstance()->select(tbl('user_levels,user_levels_permissions'), '*',
                    tbl('user_levels_permissions.user_level_id') . "='" . $user_level_id . "' 
                              AND " . tbl('user_levels_permissions.user_level_id') . ' = ' . tbl('user_levels.user_level_id'), false, false, false, 600);
                self::$user_permissions[$user_level_id] = $result[0];
            }
        }
        return self::$user_permissions[$user_level_id];
    }

    public static function getTableNameLevelPermission(): string
    {
        return self::$tableNamePermission;
    }

    public static function getTableNameLevelPermissionValue(): string
    {
        return self::$tableNamePermissionValue;
    }

    /**
     * @param $permission
     * @param $user_level_id
     * @return false|mixed
     * @throws Exception
     */
    public static function getPermission($permission, $user_level_id)
    {
        if (Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.1', '199')) {
            return (self::getPermissions($user_level_id)[$permission]['permission_value'] ?? false);
        }

        return (self::getPermissions($user_level_id)[$permission] ?? false);
    }

    /**
     * @param string $permission
     * @param int|null $user_level_id
     * @return bool
     * @throws Exception
     */
    public static function hasPermission(string $permission, $user_level_id = null): bool
    {
        return (self::getPermission($permission, $user_level_id)) == 'yes';
    }

    /**
     * @param string $permission
     * @param int|null $user_id
     * @param bool $must_be_logged
     * @return true
     * @throws Exception
     */
    public static function hasPermissionOrRedirect(string $permission, $user_id = null, bool $must_be_logged = false): bool
    {
        if ($must_be_logged && !User::getInstance()->isUserConnected()) {
            User::redirectToLogin();
        }
        if (!self::hasPermission($permission, $user_id)) {
            redirect_to(cblink(['name' => 'error_403']));
        }
        return true;
    }

    /**
     * @param $params
     * @return array
     * @throws Exception
     */
    public static function getAllPermissions($params): array
    {
        $param_userid = $params['userid'] ?? false;
        $param_user_level_id = $params['user_level_id'] ?? false;
        $param_no_values = $params['no_values'] ?? false;
        $param_first_only = $params['first_only'] ?? false;
        $param_name = $params['name'] ?? false;

        $conditions = [];
        $join = [];
        if (!$param_no_values) {
            $join[] = ' INNER JOIN ' . cb_sql_table(self::getTableNameLevelPermissionValue()) . ' ON ' . self::$tableNamePermission . '.id_user_levels_permission = ' . self::getTableNameLevelPermissionValue() . '.id_user_levels_permission';
        }
        if ($param_userid !== false) {
            $conditions[] = ' users.userid = ' . (int)$param_userid;
            $join[] = ' LEFT JOIN ' . cb_sql_table('users') . ' ON users.level = ' . self::getTableNameLevelPermissionValue() . '.user_level_id';
        }

        $select = self::getAllPermissionsFields($param_no_values);
        if ($param_user_level_id) {
            $conditions[] = ' ' . self::getTableNameLevelPermissionValue() . '.user_level_id = ' . (int)$param_user_level_id;
        }

        if ($param_name) {
            $conditions[] = ' ' . self::$tableNamePermission . '.permission_name LIKE \'%' . mysql_clean($param_name) . '%\'';
        }

        $sql = 'SELECT ' . implode(', ', $select) . '
                FROM ' . cb_sql_table(self::$tableNamePermission)
            . implode(' ', $join)
            . (empty($conditions) ? '' : ' WHERE ' . implode(' AND ', $conditions));

        $result = Clipbucket_db::getInstance()->_select($sql);
        if ($param_first_only) {
            return $result[0];
        }
        return empty($result) ? [] : $result;
    }

    /**
     * @param bool $no_values
     * @return array
     */
    private static function getAllPermissionsFields(bool $no_values = false): array
    {
        $fields_user = array_map(function ($field) {
            return self::$tableNamePermission . '.' . $field;
        }, self::$fieldsPermission);

        if (!$no_values) {
            $fields_values = array_map(function ($field) {
                return self::getTableNameLevelPermissionValue() . '.' . $field;
            }, self::$fieldsPermissionValue);
        }

        return array_merge($fields_user, $fields_values ?? []);
    }

    /**
     * @param int $user_level_id
     * @param int $id_user_levels_permission
     * @param $permission_value
     * @return void
     * @throws Exception
     */
    public static function updateUserPermissionValue(int $user_level_id, int $id_user_levels_permission, $permission_value): void
    {
        Clipbucket_db::getInstance()->update(tbl(self::getTableNameLevelPermissionValue()), ['permission_value'], [$permission_value], 'user_level_id = ' . (int)$user_level_id . ' AND id_user_levels_permission = ' . (int)$id_user_levels_permission);
    }

    /**
     * @param int $user_level_id
     * @param int $id_user_levels_permission
     * @param $permission_value
     * @return void
     * @throws Exception
     */
    public static function insertUserPermissionValue(int $user_level_id, int $id_user_levels_permission, $permission_value): void
    {
        $sql = 'INSERT IGNORE INTO '.tbl('user_levels_permissions_values').' (user_level_id,id_user_levels_permission,permission_value) VALUES (' . (int)$user_level_id . ',' . (int)$id_user_levels_permission . ',\''.mysql_clean($permission_value).'\')';
        Clipbucket_db::getInstance()->execute($sql);
    }

    /**
     * @return array
     */
    private static function getAllFields(): array
    {
        $fields = self::$fields;
        if (!Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.1', '87')) {
            $key = array_search('user_level_is_origin', $fields);
            if ($key !== false) {
                unset($fields[$key]);
            }
        }
        return array_map(function ($field) {
            return self::$tableName . '.' . $field;
        }, $fields);
    }

    /**
     * @param array $params
     * @return array|mixed
     * @throws Exception
     */
    public static function getAll(array $params=[])
    {
        $param_user_level_id = $params['user_level_id'] ?? false;
        $param_first_only = $params['first_only'] ?? false;
        $param_is_default = $params['is_default'] ?? false;
        $param_is_origin = $params['is_origine'] ?? false;
        $param_count = $params['count'] ?? false;
        $param_no_anonymous = $params['no_anonymous'] ?? false;
        $param_can_be_modified_by_current_user = $params['can_be_modified_by_current_user'] ?? false;

        $conditions = [];
        $join = [];


        if ($param_user_level_id) {
            $conditions[] = ' ' . self::$tableName . '.user_level_id = ' . (int)$param_user_level_id;
        }
        if ($param_is_default) {
            $conditions[] = ' ' . self::$tableName . '.user_level_is_default = \'' . mysql_clean($param_is_default) . '\'';
        }
        if ($param_is_origin) {
            $conditions[] = ' ' . self::$tableName . '.user_level_is_origin = \'' . mysql_clean($param_is_origin) . '\'';
        }
        if ($param_no_anonymous) {
            $conditions[] = ' ' . self::$tableName . '.user_level_name != \'Anonymous\'';
        }

        if( $param_count ){
            $select = ['COUNT(DISTINCT ' . self::$tableName . '.user_level_id) AS count'];
        } else {
            $select = self::getAllFields();
        }
        if ($param_can_be_modified_by_current_user) {
            $select[] = 'has_right_to_edit.nb_diff';
            $join[] /** @lang MySQL */ = ' LEFT JOIN ( SELECT COUNT(USER_LEVELS_PERMISSIONS_VALUES_LOG_USER.permission_value) as nb_diff, ' . self::getTableNameLevelPermissionValue() . '.user_level_id
                    FROM ' . cb_sql_table(self::getTableNameLevelPermissionValue()) . ' 
                    LEFT JOIN ' . tbl(self::getTableNameLevelPermissionValue()) . ' as USER_LEVELS_PERMISSIONS_VALUES_LOG_USER
                        ON ' . self::getTableNameLevelPermissionValue() . '.id_user_levels_permission = USER_LEVELS_PERMISSIONS_VALUES_LOG_USER.id_user_levels_permission
                                AND USER_LEVELS_PERMISSIONS_VALUES_LOG_USER.user_level_id = ' . User::getInstance()->getCurrentUserLevelID() . '
                                AND USER_LEVELS_PERMISSIONS_VALUES_LOG_USER.permission_value != ' . self::getTableNameLevelPermissionValue() . '.permission_value AND ' . self::getTableNameLevelPermissionValue() . '.permission_value = \'yes\'
                    GROUP BY  ' . self::getTableNameLevelPermissionValue() . '.user_level_id
                    ) AS has_right_to_edit ON has_right_to_edit.user_level_id = ' . self::$tableName . '.user_level_id ';
        }
        $sql = 'SELECT ' . implode(', ', $select) . '
                FROM ' . cb_sql_table(self::$tableName)
            . implode(' ', $join)
            . (empty($conditions) ? '' : ' WHERE ' . implode(' AND ', $conditions)
            . ' ORDER BY ' . self::$tableName . '.user_level_id ASC'
            );

        $result = Clipbucket_db::getInstance()->_select($sql);
        if ($param_first_only) {
            return $result[0];
        }

        if( $param_count ){
            if( empty($result) ){
                return 0;
            }
            return $result[0]['count'];
        }

        return empty($result) ? [] : $result;
    }

    /**
     * @param array $params
     * @return array
     * @throws Exception
     */
    public static function getOne(array $params): array
    {
        $params['first_only'] = true;
        return self::getAll($params) ?? [];
    }

    /**
     * @param int $user_level_id
     * @param string $user_level_name
     * @param $permissions
     * @param null $is_default
     * @return void
     * @throws Exception
     */
    public static function updateUserLevel(int $user_level_id, string $user_level_name, $permissions, $is_default = null): void
    {
        $fields = ['user_level_name'];
        $values = [$user_level_name];
        if ($is_default == 'yes' && Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.2', '87')) {
            $fields[] = 'user_level_is_default';
            $values[] = 'yes';
            Clipbucket_db::getInstance()->update(tbl('user_levels'), ['user_level_is_default'], ['no'], 'user_level_id != ' . (int)$user_level_id);
        }
        Clipbucket_db::getInstance()->update(tbl('user_levels'), $fields, $values, 'user_level_id = ' . (int)$user_level_id);

        foreach (self::getPermissions($user_level_id) as $permission) {
            if ($permission['permission_value'] == 'yes' && !isset($permissions[$permission['id_user_levels_permission']])) {
                //update no
                self::updateUserPermissionValue($user_level_id, $permission['id_user_levels_permission'], 'no');
            } elseif ($permission['permission_value'] == 'no' && isset($permissions[$permission['id_user_levels_permission']])) {
                //update yes
                self::updateUserPermissionValue($user_level_id, $permission['id_user_levels_permission'], $permissions[$permission['id_user_levels_permission']]);
            } else {
                //update other
                self::updateUserPermissionValue($user_level_id, $permission['id_user_levels_permission'], $permissions[$permission['id_user_levels_permission']]);
            }
        }
    }

    /**
     * @throws Exception
     */
    public static function addUserLevel(string $user_level_name, $permissions, $is_default = null): void
    {
        $fields = ['user_level_name'];
        $values = [$user_level_name];
        if ($is_default == 'yes') {
            $fields[] = 'user_level_is_default';
            $values[] = 'yes';
            Clipbucket_db::getInstance()->update(tbl('user_levels'), ['user_level_is_default'], ['no'], '1');
        }
        Clipbucket_db::getInstance()->insert(tbl('user_levels'), $fields, $values);
        $user_level_id = Clipbucket_db::getInstance()->insert_id();

        Migration::generateTranslation(mysql_clean(str_replace(' ', '_', strtolower($user_level_name))), [
            Language::getInstance()->getLang() => mysql_clean($user_level_name)
        ]);
        foreach (self::getPermissions(1) as $permission) {
            if ($permission['permission_value'] == 'yes' && !isset($permissions[$permission['id_user_levels_permission']])) {
                //update no
                self::insertUserPermissionValue($user_level_id, $permission['id_user_levels_permission'], 'no');
            } elseif ($permission['permission_value'] == 'no' && isset($permissions[$permission['id_user_levels_permission']])) {
                //update yes
                self::insertUserPermissionValue($user_level_id, $permission['id_user_levels_permission'], $permissions[$permission['id_user_levels_permission']]);
            } else {
                //update other
                self::insertUserPermissionValue($user_level_id, $permission['id_user_levels_permission'], $permissions[$permission['id_user_levels_permission']]);
            }
        }
    }

    /**
     * @param int $user_level_id
     * @return bool
     * @throws Exception
     */
    public static function deleteUserLevel(int $user_level_id): bool
    {
        $user_level = self::getOne(['user_level_id' => $user_level_id]);
        if (!empty($user_level)) {
            if( $user_level['user_level_is_origin'] == 'yes' || $user_level['user_level_is_default'] == 'yes'){
                e(lang('level_not_deleteable'));
                return false;
            }
            Clipbucket_db::getInstance()->update(tbl('users'), ['level'], [3], ' level = ' . (int)$user_level_id);
            Clipbucket_db::getInstance()->delete(tbl(self::getTableNameLevelPermissionValue()), ['user_level_id'], [(int)$user_level_id]);
            Clipbucket_db::getInstance()->delete(tbl(self::$tableName), ['user_level_id'], [(int)$user_level_id]);
            $inactive_user = self::getOne(['user_level_id' => 3]);
            e(lang('level_del_sucess', $inactive_user['user_level_name']), 'm');
            return true;
        }
        return false;
    }

    /**
     * @throws Exception
     */
    public static function getDefault(): array
    {
        return self::getOne([
            'is_default' => 'yes'
        ]);
    }

    /**
     * @throws Exception
     */
    public static function getDefaultId()
    {
        return self::getDefault()['user_level_id'] ?? 0;
    }

    /**
     * @throws Exception
     */
    public static function setDefault($user_level_id): bool
    {
        if (empty($user_level_id)) {
            return false;
        }

        // Prevent default on inactive user & guest
        if( in_array($user_level_id, [3,4]) ){
            return false;
        }

        $levelDetails = userquery::getInstance()->get_level_details((int)$user_level_id);
        if( empty($levelDetails) ){
            return false;
        }

        if( $levelDetails['user_level_active'] != 'yes' ){
            return false;
        }

        Clipbucket_db::getInstance()->update(tbl(self::$tableName), ['user_level_is_default'], ['yes'], ' user_level_id =' . (int)$user_level_id);
        Clipbucket_db::getInstance()->update(tbl(self::$tableName), ['user_level_is_default'], ['no'], ' user_level_id !=' . (int)$user_level_id);
        return true;
    }

    /**
     * @param int $user_id_from
     * @param int $user_id_to
     * @return bool
     * @throws Exception
     */
    public static function canLogAsUser(int $user_id_from, int $user_id_to): bool
    {
        $from_permissions = self::getAllPermissions(['userid' => $user_id_from]);
        if (empty($from_permissions)) {
            return false;
        }
        $from_permissions_with_key = array_combine(array_column($from_permissions, 'id_user_levels_permission'), $from_permissions);
        $to_permissions = self::getAllPermissions(['userid' => $user_id_to]);
        //prevent to log in as an admin if current user is not one
        if ($from_permissions[0]['user_level_id'] > 1 && $to_permissions[0]['user_level_id'] == 1) {
            return false;
        }
        //compare permission one by one and if current user have less permission than
        $to_permissions_with_key = array_combine(array_column($to_permissions, 'id_user_levels_permission'), $to_permissions);
        foreach ($to_permissions_with_key as $permission_id => $permission) {
            if ($permission['permission_value'] == 'yes' && $from_permissions_with_key[$permission_id]['permission_value'] != 'yes') {
                return false;
            }
        }
        return true;
    }

    /**
     * @param $id_user_level_target
     * @param null $id_user_level_user
     * @return bool
     * @throws Exception
     */
    public static function canUserEditUserLevel($id_user_level_target, $id_user_level_user = null): bool
    {
        if (empty($id_user_level_user) || !is_numeric($id_user_level_user)) {
            $id_user_level_user = User::getInstance()->getCurrentUserLevelID();
        }
        $sql = /** @lang MySQL */
            'SELECT COUNT(USER_LEVELS_PERMISSIONS_VALUES_LOG_USER.permission_value) as nb_diff, ' . UserLevel::getTableNameLevelPermissionValue() . '.user_level_id
                    FROM ' . cb_sql_table(UserLevel::getTableNameLevelPermissionValue()) . ' 
                    LEFT JOIN ' . tbl(UserLevel::getTableNameLevelPermissionValue()) . ' as USER_LEVELS_PERMISSIONS_VALUES_LOG_USER
                    ON ' . UserLevel::getTableNameLevelPermissionValue() . '.id_user_levels_permission = USER_LEVELS_PERMISSIONS_VALUES_LOG_USER.id_user_levels_permission
                                AND USER_LEVELS_PERMISSIONS_VALUES_LOG_USER.user_level_id = ' . $id_user_level_user . '
                                AND USER_LEVELS_PERMISSIONS_VALUES_LOG_USER.permission_value != ' . UserLevel::getTableNameLevelPermissionValue() . '.permission_value AND ' . UserLevel::getTableNameLevelPermissionValue() . '.permission_value = \'yes\'
                    WHERE ' . UserLevel::getTableNameLevelPermissionValue() . '.user_level_id = ' . (int)$id_user_level_target . '
                    GROUP BY  ' . UserLevel::getTableNameLevelPermissionValue() . '.user_level_id
                    ';
        $res = Clipbucket_db::getInstance()->_select($sql);
        return empty($res[0]['nb_diff'] ?? null);
    }

    /**
     * @return int
     * @throws Exception
     */
    public static function checkUserLevelHomepages()
    {
        $user_levels = self::getAll();
        foreach ($user_levels as $user_level) {
            $homepage_permission = self::getPermission('default_homepage', $user_level['user_level_id']);
            if (config('videosSection') != 'yes') {
                if ($homepage_permission == 'homepage') {
                    return -1;
                }
                if ($homepage_permission == 'videos' || $homepage_permission == 'public_videos') {
                    return 0;
                }
            }
            if (config('photosSection') != 'yes' && $homepage_permission == 'photos') {
                return 0;
            }
            if (config('collectionsSection') != 'yes' && $homepage_permission == 'collections') {
                return 0;
            }
            if (config('channelsSection') != 'yes' && $homepage_permission == 'channels') {
                return 0;
            }
        }
        return 1;
    }

    /**
     * @throws Exception
     */
    public static function getHomepagePermissionId()
    {
        return self::getAllPermissions([
            'first_only'=>true,
            'name' => 'homepage'
        ])['id_user_levels_permission'] ?? null;
    }

}
