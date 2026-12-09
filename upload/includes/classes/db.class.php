<?php
class Clipbucket_db
{
    private mysqli $mysqli;
    private string $db_name = '';
    private string $db_uname = '';
    private string $db_pwd = '';
    private string $db_host = '';
    private string $db_port = '3306';
    private int $total_queries = 0;

    private int $lastKeepAlive = 0;
    private int $keepAliveEverySec = 60;

    private static bool $available = false;

    private static self $db;

    public static function getInstance(): self
    {
        if( empty(self::$db) ){
            self::$db = new self();
        }
        return self::$db;
    }

    /**
     * @throws Exception
     */
    public function __construct(){
        global $DBHOST, $DBNAME, $DBUSER, $DBPASS, $DBPORT;
        $this->connect($DBHOST, $DBNAME, $DBUSER, $DBPASS, ($DBPORT ?? '3306'));
    }

    /**
     * Connect to mysqli Database
     *
     * @param string $host
     * @param string $name
     * @param string $uname
     * @param string $pwd
     * @param string $port
     * @return bool|void
     *
     * @throws Exception
     */
    function connect(string $host = '', string $name = '', string $uname = '', string $pwd = '', string $port = '3306')
    {
        try {
            if (empty($host)) {
                $host = $this->db_host;
            } else {
                $this->db_host = $host;
            }

            if (empty($name)) {
                $name = $this->db_name;
            } else {
                $this->db_name = $name;
            }

            if (empty($uname)) {
                $uname = $this->db_uname;
            } else {
                $this->db_uname = $uname;
            }

            if (empty($pwd)) {
                $pwd = $this->db_pwd;
            } else {
                $this->db_pwd = $pwd;
            }

            if (empty($port)) {
                $port = $this->db_port;
            } else {
                $this->db_port = $port;
            }

            $this->mysqli = new mysqli($host, $uname, $pwd, $name, $port);
            if ($this->mysqli->connect_errno) {
                return false;
            }

            $this->execute('SET NAMES "utf8mb4"');
            self::$available = true;
            $this->lastKeepAlive = time();
        } catch (\Exception $e) {
            $error = $e->getMessage();
            error_log($error);
            if (System::isInDev()) {
                DiscordLog::sendDump($error);
                throw new Exception($e);
            } else {
                redirect_to(DirPath::getUrl('root') . 'maintenance.php');
            }
        }
    }

    public static function isAvailable(): bool
    {
        return self::$available;
    }

    /**
     * Select elements from database with query
     *
     * @param : { string } { $query } { mysql query to run }
     *
     * @return array : { array } { $data } { array of selected data }
     * @throws Exception
     */
    function _select($query, $cached_time = -1, $cached_key = ''): array
    {
        try {
            $redis = CacheRedis::getInstance();
            if ($redis->isEnabled() && $cached_time != -1) {
                if( System::isInDev()
                    && (!defined('IS_AJAX') || (defined('IS_AJAX') && !IS_AJAX))
                    && (!defined('IS_SSE') || (defined('IS_SSE') && !IS_SSE))
                    && php_sapi_name() != 'cli')
                {
                    $start = microtime(true);
                    $return = $redis->get($cached_key . ':' . $query);
                    $end = microtime(true);
                    $timetook = $end - $start;
                    if (!empty($return)) {
                        devWitch($query, 'select', $timetook, true);
                    }
                } else {
                    $return = $redis->get($cached_key . ':' . $query);
                }

                if (!empty($return)) {
                    return $return;
                }
            }
            $result = $this->execute($query, 'select');
            $data = [];
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $data[] = $row;
                }
                $result->close();
            }

            if ($redis->isEnabled() && $cached_time != -1 && !empty($data)) {
                $redis->set($cached_key.':'.$query, $data, $cached_time);
            }
        } catch (\Exception $e) {
            if ($e->getMessage() == 'lang_not_installed' || $e->getMessage() == 'version_not_installed') {
                throw $e;
            }
            $this->handleError($query);
        }
        return $data;
    }

    /**
     * Select elements from database with numerous conditions
     *
     * @param : { string } { $tbl } { table to select data from }
     * @param string $fields
     * @param bool $cond
     * @param bool $limit
     * @param bool $order
     * @param bool $ep
     *
     * @return array : { array } { $data } { array of selected data }
     * @throws Exception
     */
    function select($tbl, $fields = '*', $cond = false, $limit = false, $order = false, $ep = false, $cached_time = -1, $cached_key = ''): array
    {
        $query_params = '';

        if ($cond) {
            $query_params .= ' WHERE ' . $cond;
        }
        if ($order) {
            $query_params .= ' ORDER BY ' . $order;
        }
        if ($limit) {
            $query_params .= ' LIMIT ' . $limit;
        }

        $query = 'SELECT ' . $fields . ' FROM ' . $tbl . $query_params . ' ' . $ep;
        return $this->_select($query, $cached_time, $cached_key);
    }

    /**
     * Count values in given table using MySQL COUNT
     *
     * @param : { string }   { $tbl } { table to count data from }
     * @param string $fields
     * @param bool $cond
     *
     * @return bool|int
     * @throws Exception
     */
    function count($tbl, $fields = '*', $cond = false, $ep = '',$cached_time = -1, $cached_key = '')
    {
        $condition = '';
        if ($cond) {
            $condition = ' WHERE ' . $cond;
        }
        $query = 'SELECT COUNT(' . $fields . ') FROM ' . $tbl . $condition . $ep;

        $result = $this->_select($query, $cached_time, $cached_key);

        if ($result) {
            $fields = $result[0];
            foreach ($fields as $field) {
                return $field;
            }
        }

        return false;
    }

    /**
     * Get row using query
     *
     * @param : { string } { $query } { query to run to get row }
     *
     * @return array|void
     * @throws Exception
     */
    function GetRow($query)
    {
        $result = $this->_select($query);
        if ($result) {
            return $result[0];
        }
    }

    /**
     * Execute a MYSQL query directly without processing
     *
     * @param : { string } { $query } { query that you want to execute }
     *
     * @return bool|mysqli_result
     * @throws Exception
     */
    function execute($query, $type = 'execute')
    {
        $this->ping();

        try {
            if (System::isInDev()) {
                if (
                    (!defined('IS_AJAX') || (defined('IS_AJAX') && !IS_AJAX))
                    && (!defined('IS_SSE') || (defined('IS_SSE') && !IS_SSE))
                    && php_sapi_name() != 'cli') {
                    $start = microtime(true);
                    $data = $this->mysqli->query($query);
                    $end = microtime(true);
                    $timetook = $end - $start;
                    devWitch($query, $type, $timetook, false);
                } else {
                    $data = $this->mysqli->query($query);
                }
            } else {
                $data = $this->mysqli->query($query);
            }
            $this->handleError($query);
            return $data;
        } catch (Exception $e) {
            if ($e->getMessage() == 'lang_not_installed' || $e->getMessage() == 'version_not_installed') {
                throw $e;
            }
            $this->handleError($query);
        }
        return false;
    }

    /**
     * @param $sql
     * @return void
     * @throws Exception
     */
    public function executeThrowException($sql): void
    {
        try{
            $this->mysqli->query($sql);
        }
        catch(mysqli_sql_exception $e){
            if( System::isInDev() ){
                e('SQL : ' . $sql);
                DiscordLog::sendDump('SQL : ' . $sql);
                throw new Exception($e->getMessage().PHP_EOL. 'SQL : ' . $sql , 0 ,$e);
            }
            throw $e;
        }

        if ($this->mysqli->error != '') {
            throw new Exception('SQL : ' . $sql . "\n" . 'ERROR : ' . $this->mysqli->error);
        }
    }

    /**
     * Update database fields { table, fields, values style }
     *
     * @param string $tbl
     * @param array $flds
     * @param array $vls
     * @param string $cond
     * @param null $ep
     *
     * @return mysqli_result|bool
     * @throws Exception
     * @internal param $ : { string } { $tbl } { table to ujpdate values in }
     * @internal param $ : { array } { $flds } { array of fields you want to update }
     * @internal param $ : { array } { $vls } { array of values to update against fields }
     * @internal param $ : { string } { $cond } { mysql condition for query }
     * @internal param $ : { string } { $ep } { extra parameter after condition }
     */
    function update($tbl, $flds, $vls, $cond, $ep = null): mysqli_result|bool
    {
        $this->ping();

        $total_fields = count($flds);
        $count = 0;
        $fields_query = '';
        for ($i = 0; $i < $total_fields; $i++) {
            $count++;
            $val = ($vls[$i]);
            preg_match('/\|no_mc\|/', $val, $matches);
            if ($matches) {
                $val = preg_replace('/\|no_mc\|/', '', $val);
            } else {
                $val = $this->clean_var($val);
            }

            if (strtoupper($val) == 'NULL') {
                $fields_query .= $flds[$i] . '= NULL';
            } else {
                $needle = substr($val, 0, 3);
                if ($needle != '|f|') {
                    $fields_query .= $flds[$i] . "='" . $val . "'";
                } else {
                    $val = substr($val, 3, strlen($val));
                    $fields_query .= $flds[$i] . '=' . $val;
                }
            }

            if ($total_fields != $count) {
                $fields_query .= ',';
            }
        }
        //Complete Query
        $query = 'UPDATE ' . $tbl . ' SET ' . $fields_query . ' WHERE ' . $cond . ' ' . $ep;

        return $this->execute($query, 'update');
    }

    /**
     * Update database fields { table, associative array style }
     *
     * @param      $tbl
     * @param      $fields
     * @param      $cond
     * @param null $ep
     *
     * @return bool : { boolean }
     *
     * @throws Exception
     * @internal param $ : { array } { $fields } { associative array with fields and values }
     * @internal param $ : { string } { $cond } { mysql condition for query }
     * @internal param $ : { string } { $tbl } { table to update values in }
     */
    function db_update($tbl, $fields, $cond, $ep = null): bool
    {
        $this->ping();

        $count = 0;
        $fields_query = '';
        foreach ($fields as $field => $val) {
            if ($count > 0) {
                $fields_query .= ',';
            }
            $needle = substr($val, 0, 2);
            if ($needle != '{{') {
                $value = "'" . mysql_clean($val) . "'";
            } else {
                $val = substr($val, 2, strlen($val) - 4);
                $value = mysql_clean($val);
            }

            $fields_query .= $field . "=$value ";
            $count += $count;
        }
        //Complete Query
        $query = 'UPDATE ' . $tbl . ' SET ' . $fields_query . ' WHERE ' . $cond . ' ' . $ep;
        $this->execute($query, 'update');
        return true;
    }

    /**
     * Delete an element from database
     *
     * @param string $tbl
     * @param array $flds
     * @param array $vls
     * @param null $ep
     *
     * @throws Exception
     * @internal param $ : { array } { $flds } { array of fields to update }
     * @internal param $ : { array } { $vlds } { array of values to update against fields }
     * @internal param $ : { string } { $ep } { extra parameters to consider }
     * @internal param $ : { string } { $tbl } { table to delete value from }
     */
    function delete(string $tbl, array $flds, array $vls, $ep = null): void
    {
        $this->ping();

        $total_fields = count($flds);
        $fields_query = '';
        $count = 0;
        for ($i = 0; $i < $total_fields; $i++) {
            $count++;
            preg_match('/\|no_mc\|/', $vls[$i], $matches);
            if ($matches) {
                $val = preg_replace('/\|no_mc\|/', '', $vls[$i]);
            } else {
                $val = $this->clean_var($vls[$i]);
            }
            $needle = substr($val, 0, 3);
            if ($needle != '|f|') {
                $fields_query .= $flds[$i] . "='" . $val . "'";
            } else {
                $val = substr($val, 3, strlen($val));
                $fields_query .= $flds[$i] . '=' . $val;
            }
            if ($total_fields != $count) {
                $fields_query .= ' AND ';
            }
        }
        //Complete Query
        $query = 'DELETE FROM ' . $tbl . ' WHERE ' . $fields_query . ' ' . $ep;
        if (isset($this->total_queries)) {
            $this->total_queries++;
        }
        $this->execute($query, 'delete');
    }

    /**
     * Function used to insert values in database { table, fields, values style }
     *
     * @param string $tbl
     * @param array $flds
     * @param array $vls
     * @param null $ep
     * @param bool $ignore
     * @return int|string|void : { integer } { $insert_id } { id of inserted element }
     *
     * @throws Exception
     * @internal param $ : { string } { $tbl } { table to insert values in }
     * @internal param $ : { array } { $flds } { array of fields to update }
     * @internal param $ : { array } { $vlds } { array of values to update against fields }
     * @internal param $ : { string } { $ep } { extra parameters to consider }
     */
    function insert(string $tbl, array $flds, array $vls, $ep = null, bool $ignore = false)
    {
        $this->ping();

        $total_fields = count($flds);
        $count = 0;
        $fields_query = '';
        $values_query = '';
        foreach ($flds as $field) {
            $count++;
            $fields_query .= $field;
            if ($total_fields != $count) {
                $fields_query .= ',';
            }
        }
        $total_values = count($vls);
        $count = 0;
        foreach ($vls as $value) {
            $count++;
            preg_match('/\|no_mc\|/', $value, $matches);
            if ($matches) {
                $val = preg_replace('/\|no_mc\|/', '', $value);
            } else {
                $val = $this->clean_var($value);
            }
            if( in_array(strtoupper($val), ['NULL', 'NOW()']) ){
                $values_query .= strtoupper($val);
            } else {
                $needle = substr($val, 0, 3);
                if ($needle == '|f|') {
                    $val = substr($val, 3, strlen($val));
                    $values_query .=  $val ;
                } else {
                    $values_query .= "'" . $val . "'";
                }
            }

            if ($total_values != $count) {
                $values_query .= ',';
            }
        }
        $ignore_sql = '';
        if( $ignore ){
            $ignore_sql = 'IGNORE';
        }
        $query = "INSERT $ignore_sql INTO $tbl ($fields_query) VALUES ($values_query) $ep";
        if (isset($this->total_queries)) {
            $this->total_queries++;
        }

        try {
            $this->mysqli->query($query);
            $this->handleError($query);
            return $this->insert_id();
        } catch (\Exception $e) {
            $this->handleError($query);
        }

    }

    /**
     * Returns last insert id.
     *
     * Always use this right after calling insert method or before
     * making another mysqli query.
     *
     * @return int|string
     */
    function insert_id()
    {
        return $this->mysqli->insert_id;
    }

    /**
     * Clean variable for mysql
     *
     * @param $var
     *
     * @return string
     * @throws Exception
     */
    function clean_var($var): string
    {
        $this->ping();
        return $this->mysqli->real_escape_string($var);
    }

    /**
     * @param $query
     * @return void
     * @throws Exception
     */
    private function handleError($query): void
    {
        if ($this->getError() != '') {
            //customize exceptions
            if (preg_match('/language.*doesn\'t exist/', $this->getError())) {
                throw new \Exception('lang_not_installed');
            }
            if (preg_match('/version.*doesn\'t exist/', $this->getError())) {
                throw new \Exception('version_not_installed');
            }
            if (str_contains($this->getError(), 'doesn\'t exist')) {
                error_log('SQL : ' . $query);
                error_log('ERROR : ' . $this->getError());
                DiscordLog::sendDump('SQL : ' . $query);
                DiscordLog::sendDump('ERROR : ' . $this->getError());
                throw new \Exception('missing_table');
            }
            $backstack = debug_backtrace_string();
            if (preg_match('/classes\/migration\/migration\.class.*->start\(\)/', $backstack)) {
                throw new \Exception($this->getError());
            }
            if (System::isInDev()) {
                e('SQL : ' . $query);
                e('ERROR : ' . $this->getError());
                error_log('SQL : ' . $query);
                error_log('ERROR : ' . $this->getError());
                error_log(debug_backtrace_string());
                DiscordLog::sendDump('SQL : ```' . $query . '```');
                DiscordLog::sendDump('ERROR : ' . $this->getError());
                DiscordLog::sendDump($backstack);
            } else {
                e(lang('technical_error'));
            }
        }
    }

    /**
     * @throws Exception
     */
    private function ping(): void
    {
        $now = time();
        if (($now - $this->lastKeepAlive) < $this->keepAliveEverySec) {
            return;
        }

        try {
            $this->mysqli->query('DO 1');
            $this->lastKeepAlive = $now;
            return;
        } catch (\Throwable $e) {
            error_log('SQL ERROR : ' . ($this->mysqli->error ?? $e->getMessage()));
            $this->connect();
        }
    }

    /**
     * Get effect rows
     */
    function Affected_Rows()
    {
        return $this->mysqli->affected_rows;
    }

    function getError()
    {
        return $this->mysqli->error;
    }

    /**
     * @return void
     */
    function rollback(): void
    {
        $this->mysqli->rollback();
    }

    /**
     * @return void
     */
    function commit(): void
    {
        $this->mysqli->commit();
    }

    /**
     * @return void
     */
    function begin_transaction(): void
    {
        $this->mysqli->begin_transaction();
    }

    public function getDBName(): string
    {
        return $this->db_name;
    }

    public function close(){
        $this->mysqli->close();
    }

}
