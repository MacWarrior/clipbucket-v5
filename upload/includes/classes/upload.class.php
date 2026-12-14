<?php
class Upload
{
    private static self $instance;
    public static function getInstance(): self
    {
        if( empty(self::$instance) ){
            self::$instance = new self();
        }
        return self::$instance;
    }

    var $custom_form_fields = [];  //Step 1 of Uploading
    var $custom_form_fields_groups = []; //Groups of custom fields
    var $custom_upload_fields = []; //Step 2 of Uploading
    var $actions_after_video_upload = ['activate_video_with_file'];

    var $types_thumb = [
        'c' => 'custom',
        'p' => 'poster',
        'b' => 'backdrop',
        'a' => 'auto'
    ];

    /**
     * Function used to validate upload form fields
     *
     * @param null $array
     * @param bool $is_upload
     * @throws Exception
     */
    function validate_video_upload_form($array = null, $is_upload = false, ?array $imported_translation = null): void
    {
        //First Load All Fields in an array
        $required_fields = $this->loadRequiredFields($array);
        $location_fields = $this->loadLocationFields($array);
        $option_fields = $this->loadOptionFields($array);

        $date_recorded = DateTime::createFromFormat(config('date_format'), $location_fields['date_recorded']['value']);
        if ($date_recorded) {
            $location_fields['date_recorded']['value'] = $date_recorded->format('Y-m-d');
        }

        if ($array == null) {
            $array = $_POST;
        }

        if (is_array($_FILES)) {
            $array = array_merge($array, $_FILES);
        }

        //Merging Array
        $upload_fields = array_merge($required_fields, $location_fields, $option_fields);
        if (VideoTranslations::isEnabled()) {
            if (array_key_exists('video_translations', $array)) {
                VideoTranslations::validateForm($array, $required_fields);
                unset($upload_fields['title'], $upload_fields['desc']);
            } elseif ($imported_translation !== null) {
                unset($upload_fields['title'], $upload_fields['desc']);
                if (isset($imported_translation['title'])) {
                    validate_cb_form([$required_fields['title']], $imported_translation);
                }
                if (isset($imported_translation['description'])) {
                    validate_cb_form([$required_fields['desc']], $imported_translation);
                }
            } elseif (!is_string($array['title'] ?? null) || !is_string($array['description'] ?? null)) {
                e(lang('missing_params'));
                return;
            }
        }

        //Adding Custom Upload Fields
        if (count($this->custom_upload_fields) > 0 && $is_upload) {
            $upload_fields = array_merge($upload_fields, $this->custom_upload_fields);
        }
        //Adding Custom Form Fields
        if (count($this->custom_form_fields) > 0) {
            $upload_fields = array_merge($upload_fields, $this->custom_form_fields);
        }

        validate_cb_form($upload_fields, $array);
    }

    /**
     * @throws Exception
     */
    function submit_upload($array = null)
    {
        if (!$array) {
            $array = $_POST;
        }

        $this->validate_video_upload_form($array, true);

        $errors = errorhandler::getInstance()->get_error();
        if( !empty($errors) ){
            return false;
        }

        $userid = user_id();
        if (!$userid) {
            if (User::getInstance()->hasPermission('allow_video_upload')) {
                $userid = userquery::getInstance()->get_anonymous_user();
            } else {
                e(lang('you_not_logged_in'));
                return false;
            }
        } else if (!User::getInstance()->hasPermission('allow_video_upload')) {
            e(lang('insufficient_privileges'));
            return false;
        }

        $required_fields = $this->loadRequiredFields($array);
        $location_fields = $this->loadLocationFields($array);
        $option_fields = $this->loadOptionFields($array);

        $upload_fields = array_merge($required_fields, $location_fields, $option_fields);
        $translations_enabled = VideoTranslations::isEnabled();
        if ($translations_enabled) {
            $translations = VideoTranslations::values($array);
            unset($upload_fields['title'], $upload_fields['desc']);
        }
        //Adding Custom Upload Fields
        if (count($this->custom_upload_fields) > 0) {
            $upload_fields = array_merge($upload_fields, $this->custom_upload_fields);
        }
        //Adding Custom Form Fields
        if (count($this->custom_form_fields) > 0) {
            $upload_fields = array_merge($upload_fields, $this->custom_form_fields);
        }

        if (is_array($_FILES)) {
            $array = array_merge($array, $_FILES);
        }

        foreach ($upload_fields as $field) {
            $name = formObj::rmBrackets($field['name']);
            $val = $array[$name];

            if (empty($val) && !empty($field['default_value'])) {
                $val = $field['default_value'];
            }

            if( empty($val) && $field['required'] == 'no'){
                continue;
            }

            if (!empty($field['validate_function'])) {
                $val = $field['validate_function']($val);
            }

            if (!empty($field['db_field'])) {
                $query_field[] = $field['db_field'];
            }

            if( !empty($field['clean_func']) && !apply_func($field['clean_func'], $val) ){
                $val = apply_func($field['clean_func'], $val);
            }

            if (!empty($field['db_field'])) {
                $query_val[] = $val;
            }
        }

        //Adding Video Code
        $query_field[] = 'file_name';
        $file_name = mysql_clean($array['file_name']);
        $query_val[] = $file_name;

        if (!empty($array['file_type'])) {
            $query_field[] = 'file_type';
            $query_val[] = $array['file_type'];
        }

        if (!isset($array['file_directory']) && isset($array['time_stamp'])) {
            $query_field[] = 'file_directory';
            $file_directory = create_dated_folder(null, $array['time_stamp']);
            $query_val[] = $file_directory;
        } else {
            if (isset($array['file_directory'])) {
                $query_field[] = 'file_directory';
                $file_directory = mysql_clean($array['file_directory']);
                $query_val[] = $file_directory;
            }
        }

        //Userid
        $query_field[] = 'userid';

        if (!$array['userid']) {
            $query_val[] = $userid;
        } else {
            $query_val[] = $array['userid'];
        }

        if (isset($array['serverUrl'])) {
            $query_field[] = 'file_thumbs_path';
            $query_val[] = $array['thumbsUrl'];
        }

        //video_version
        $query_field[] = 'video_version';
        $query_val[] = Update::getInstance()->getCurrentCoreVersion();

        if (!Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '14')) {
            //thumbs_version
            $query_field[] = 'thumbs_version';
            $query_val[] = Update::getInstance()->getCurrentCoreVersion();
        }

        //Upload Ip
        $query_field[] = 'uploader_ip';
        $query_val[] = Network::get_remote_ip();

        //Setting Activation Option
        $query_field[] = 'active';
        $query_val[] = config('activation') || (config('video_enable_nsfw_check') =='yes' && AIVision::isAvailable()) ? 'no' : 'yes';

        $query_field[] = 'date_added';
        $query_val[] = dateNow();

        $insert_id = file_name_exists($file_name);
        if (!$insert_id) {
            //Adding Video Key
            $query_field[] = 'videokey';
            $query_val[] = $this->video_keygen();

            if (config('stay_mp4') == 'yes') {
                $query_field[] = 'status';
                $query_val[] = 'Successful';
            }

            if( !Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.0', '264') ){
                $query_field[] = 'tags';
                $query_val[] = '';
            }
            $insert_id = Clipbucket_db::getInstance()->insert(tbl('video'), $query_field, $query_val);
            if (!$insert_id) {
                e(lang('error_occured'));
                return false;
            }
            if ($translations_enabled) {
                VideoTranslations::save($insert_id, $translations, isset($array['video_translations']));
            }
            Tags::saveTags($array['tags'] ?? '', 'video', $insert_id);

            if (Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '246') && !empty($array['tracks'])) {
                $order = 0;
                foreach ($array['tracks'] as $key => $track) {
                    $sql = 'INSERT IGNORE INTO ' . tbl('video_audio_tracks') . '(`videoid`, `track_number`, `title`, `order`) VALUES (' . $insert_id . ', ' . $key . ', \'' . mysql_clean($track) . '\', ' . $order . ')';
                    $order++;
                    Clipbucket_db::getInstance()->execute($sql);
                }
            }
            if (Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.0', '331')) {
                Category::getInstance()->saveLinks('video', $insert_id, $array['category']);
            }

            //logging Upload
            insert_log('upload_video', [
                'success'       => $insert_id ? 'yes' : 'no',
                'action_obj_id' => $insert_id,
                'userid'        => $userid,
                'details'       => $translations_enabled ? $translations[VideoTranslations::defaultLanguageId()]['title'] : $array['title']
            ]);

            Clipbucket_db::getInstance()->update(tbl('users'), ['total_videos'], ['|f|total_videos+1'], ' userid=\'' . $userid . '\'');

            update_video_status($file_name, 'Waiting');

            //Adding Video Feed
            addFeed([
                'action'    => 'upload_video',
                'object_id' => $insert_id,
                'object'    => 'video'
            ]);
            return $insert_id;
        }

        // Case when video already exists
        $condition = 'file_name = \'' . mysql_clean($file_name) . '\'';
        Clipbucket_db::getInstance()->update(tbl('video'), $query_field, $query_val, $condition);
        if ($translations_enabled) {
            VideoTranslations::save($insert_id, $translations, isset($array['video_translations']));
        }
        return true;
    }


    /**
     * FUNCTION USED TO LOAD UPLOAD FORM REQUIRED FIELDS
     * title [Text Field]
     * description [Text Area]
     * tags [Text Field]
     * categories [Check Box]
     *
     * @param null $default
     *
     * @return array
     * @throws Exception
     */
    function loadRequiredFields($default = null): array
    {
        if ($default == null) {
            $default = $_POST;
        }

        $title = $default['title'] ?? '';
        $desc = $default['description'] ?? '';


        $hint_tags = config('allow_tag_space') =='yes' ? '<span class="fa fa-question-circle tips" style="margin-left: 5px;" title=\''.lang('use_tab_tag').'\'></span>' : '';

        $uploadFormRequiredFieldsArray = [
            /**
             * this function will create initial array for fields
             * this will tell
             * array(
             *       title [text that will represents the field]
             *       type [type of field, either radio button, textfield or text area]
             *       name [name of the fields, input NAME attribute]
             *       id [id of the fields, input ID attribute]
             *       value [value of the fields, input VALUE attribute]
             *       id [name of the fields, input NAME attribute]
             *       size
             *       class
             *       label
             *       extra_params
             *       hint_1 [hint before field]
             *       hint_2 [hint after field]
             *       anchor_before [before after field]
             *       anchor_after [anchor after field]
             *      )
             */

            'title' => [
                'title'      => lang('vdo_title'),
                'type'       => 'textfield',
                'name'       => 'title',
                'id'         => 'title',
                'value'      => $title,
                'size'       => '45',
                'db_field'   => 'title',
                'required'   => 'yes',
                'min_length' => config('min_video_title'),
                'max_length' => config('max_video_title')
            ],
            'desc'  => [
                'title'        => lang('vdo_desc'),
                'type'         => 'textarea',
                'name'         => 'description',
                'class'        => 'desc',
                'value'        => $desc,
                'extra_params' => ' rows="4"',
                'db_field'     => 'description',
                'required'     => 'yes',
                'anchor_after' => 'after_desc_compose_box',
                'min_length' => config('min_video_desc'),
                'max_length' => config('max_video_desc')
            ],
            'tags_video'  => [
                'title'             => lang('tag_title'),
                'type'              => 'hidden',
                'name'              => 'tags_video',
                'id'                => 'tags_video',
                'value'             => genTags($default['tags_video']),
                'hint_1'            => $hint_tags,
                'required'          => 'no',
                'validate_function' => 'genTags'
            ]
        ];

        if( config('enable_video_genre') == 'yes' ){
            $uploadFormRequiredFieldsArray['tags_genre'] = [
                'title'             => lang('genre'),
                'type'              => 'hidden',
                'name'              => 'tags_genre',
                'id'                => 'tags_genre',
                'value'             => genTags($default['tags_genre']),
                'hint_1'            => $hint_tags,
                'required'          => 'no',
                'validate_function' => 'genTags'
            ];
        }
        if( config('enable_video_categories') != 'no' ){
            if (empty($default['category'])) {
                $cat_array = [];
            }elseif (is_array($default['category'])) {
                $cat_array = $default['category'];
            } else {
                $cat_array = explode(',', $default['category']);
            }
            $uploadFormRequiredFieldsArray['cat'] = [
                'title'                     => lang('vdo_cat'),
                'type'                      => 'checkbox',
                'name'                      => 'category[]',
                'id'                        => 'category',
                'value'                     => $cat_array,
                'required'                  => 'yes',
                'validate_function'         => 'Category::validate',
                'second_parameter_validate' => 'video',
                'invalid_err'               => lang('vdo_cat_err3'),
                'display_function'          => 'convert_to_categories'
            ];
            if (config('video_categories') > 0 && is_array($cat_array)) {
                $uploadFormRequiredFieldsArray['cat']['hint_1'] = lang('vdo_cat_msg', config('video_categories'));
            }
        }
        if( config('enable_video_actor') == 'yes' ){
            $uploadFormRequiredFieldsArray['tags_actors'] = [
                'title'             => lang('actors'),
                'type'              => 'hidden',
                'name'              => 'tags_actors',
                'id'                => 'tags_actors',
                'value'             => genTags($default['tags_actors']),
                'hint_1'            => $hint_tags,
                'required'          => 'no',
                'validate_function' => 'genTags'
            ];
        }

        if( config('enable_video_producer') == 'yes' ){
            $uploadFormRequiredFieldsArray['tags_producer'] = [
                'title'             => lang('producer'),
                'type'              => 'hidden',
                'name'              => 'tags_producer',
                'id'                => 'tags_producer',
                'value'             => genTags($default['tags_producer']),
                'hint_1'            => $hint_tags,
                'required'          => 'no',
                'validate_function' => 'genTags'
            ];
        }

        if( config('enable_video_executive_producer') == 'yes' ){
            $uploadFormRequiredFieldsArray['tags_executive_producer'] = [
                'title'             => lang('executive_producer'),
                'type'              => 'hidden',
                'name'              => 'tags_executive_producer',
                'id'                => 'tags_executive_producer',
                'value'             => genTags($default['tags_executive_producer']),
                'hint_1'            => $hint_tags,
                'required'          => 'no',
                'validate_function' => 'genTags'
            ];
        }

        if( config('enable_video_director') == 'yes' ){
            $uploadFormRequiredFieldsArray['tags_director'] = [
                'title'             => lang('director'),
                'type'              => 'hidden',
                'name'              => 'tags_director',
                'id'                => 'tags_director',
                'value'             => genTags($default['tags_director']),
                'hint_1'            => $hint_tags,
                'required'          => 'no',
                'validate_function' => 'genTags'
            ];
        }

        if( config('enable_video_crew') == 'yes' ){
            $uploadFormRequiredFieldsArray['tags_crew'] = [
                'title'             => lang('crew'),
                'type'              => 'hidden',
                'name'              => 'tags_crew',
                'id'                => 'tags_crew',
                'value'             => genTags($default['tags_crew']),
                'hint_1'            => $hint_tags,
                'required'          => 'no',
                'validate_function' => 'genTags'
            ];
        }

        if (((FRONT_END && config('enable_external_rate_ratings_on_fo') == 'yes') || BACK_END)
            && Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.3', '138')
        ) {
            if (config('enable_external_rate_field') == 'yes') {
                $uploadFormRequiredFieldsArray['external_rate'] = [
                    'title'             => ucfirst(lang('external_rate')),
                    'type'              => 'number',
                    'name'              => 'external_rate',
                    'id'                => 'external_rate',
                    'value'             => $default['external_rate'],
                    'required'          => 'no',
                    'min'               => 0,
                    'max'               => 10,
                    'db_field'          => 'external_rate',
                    'hint_icon'         => lang('external_video_rate'),
                    'validate_function' => 'floatval'
                ];
            }
            if (config('enable_external_ratings_field') == 'yes') {
                $uploadFormRequiredFieldsArray['external_ratings'] = [
                    'title'             => ucfirst(lang('external_ratings')),
                    'type'              => 'number',
                    'name'              => 'external_ratings',
                    'id'                => 'external_ratings',
                    'value'             => $default['external_ratings'],
                    'required'          => 'no',
                    'min'               => 0,
                    'db_field'          => 'external_ratings',
                    'hint_icon'         => lang('external_video_ratings'),
                    'validate_function' => 'intval'
                ];
            }
        }

        $tracks = $default['tracks'];
        if (!empty($tracks)) {
            $uploadFormRequiredFieldsArray['audio_track'] = [
                'title'    => lang('track_title'),
                'type'     => 'dropdown',
                'name'     => 'track',
                'id'       => 'track',
                'value'    => $tracks,
                'required' => 'no'
            ];
        }

        //Setting Anchors
        $uploadFormRequiredFieldsArray['desc']['anchor_before'] = 'before_desc_compose_box';

        //Setting Sizes
        return $uploadFormRequiredFieldsArray;
    }

    /**
     * FUNCTION USED TO LOAD FORM OPTION FIELDS
     * broadacast [Radio Button]
     * embedding [Radio Button]
     * rating [Radio Button]
     * comments [Radio Button]
     * comments rating [Radio Button]
     *
     * @param null $default
     *
     * @return array
     * @throws Exception
     */
    function loadOptionFields($default = null): array
    {
        if ($default == null) {
            $default = $_POST;
        }

        $broadcast = $default['broadcast'] ?? (config('enable_public_video_page') == 'yes' ? 'logged':'public');

        //Checking weather to enabled or disable password field
        $video_user_disable = 'disabled="disabled" ';

        if ($broadcast == 'unlisted') {
            $video_pass_disable = '';
        } else {
            if ($broadcast == 'private') {
                $video_user_disable = '';
            }
        }

        $hint_tags = config('allow_username_spaces') =='yes' ? '<span class="fa fa-question-circle tips" style="margin-left: 5px;" title=\''.lang('use_tab_tag').'\'></span>' : '';

        $fields = [];
        if( config('enable_age_restriction') == 'yes' ) {
            $fields['age_restriction'] = [
                'title'             => lang('age_restriction'),
                'type'              => 'textfield',
                'name'              => 'age_restriction',
                'id'                => 'age_restriction',
                'value'             => $default['age_restriction'],
                'db_field'          => 'age_restriction',
                'required'          => 'no',
                'hint_2'            => lang('info_age_restriction'),
                'validate_function' => 'ageRestriction',
            ];
        }

        $fields['broadcast'] = [
            'title'             => lang('vdo_br_opt'),
            'type'              => 'dropdown',
            'name'              => 'broadcast',
            'value'             => Video::getInstance()->getBroadcastOption(),
            'checked'           => $broadcast,
            'db_field'          => 'broadcast',
            'required'          => 'no',
            'display_function'  => 'display_sharing_opt',
            'default_value'     => 'public'
        ];

        $fields['video_password'] = [
            'title'      => lang('video_password'),
            'type'       => 'password',
            'name'       => 'video_password',
            'id'         => 'video_password',
            'value'      => $default['video_password'],
            'db_field'   => 'video_password',
            'required'   => 'no',
            'extra_tags' => " $video_pass_disable ",
            'hint_2'     => lang('set_video_password')
        ];
        if (Update::IsCurrentDBVersionIsHigherOrEqualTo('5.5.2', '72')) {
            $fields['video_users'] = [
                'title'                     => lang('video_users'),
                'type'                      => 'hidden',
                'name'                      => 'video_users',
                'id'                        => 'video_users',
                'value'                     => genTags($default['video_users']),
                'required'                  => 'no',
                'extra_tags'                => " $video_user_disable ",
                'hint_1'                    => $hint_tags,
                'validate_function'         => 'video_users',
                'second_parameter_validate' => true //don't display warning if unknown user
            ];
        }

        if( config('enable_comments_video') == 'yes' ){
            $fields['comments'] = [
                'type'              => 'checkboxv2',
                'name'              => 'allow_comments',
                'value'             => 'yes',
                'label'             => lang('vdo_allow_comm'),
                'checked'           => $default['allow_comments'] ?? 'no',
                'db_field'          => 'allow_comments',
                'required'          => 'no',
                'validate_function' => 'yes_or_no'
            ];

            $fields['commentsvote'] = [
                'type'              => 'checkboxv2',
                'name'              => 'comment_voting',
                'value'             => 'yes',
                'label'             => lang('video_allow_comment_vote'),
                'checked'           => $default['comment_voting'] ?? 'no',
                'db_field'          => 'comment_voting',
                'required'          => 'no',
                'validate_function' => 'yes_or_no'
            ];
        }

        $fields['rating'] = [
            'type'              => 'checkboxv2',
            'name'              => 'allow_rating',
            'value'             => 'yes',
            'label'             => lang('vdo_allow_rating'),
            'checked'           => $default['allow_rating'] ?? 'no',
            'db_field'          => 'allow_rating',
            'required'          => 'no',
            'validate_function' => 'yes_or_no'
        ];

        $fields['embedding'] = [
            'type'              => 'checkboxv2',
            'name'              => 'allow_embedding',
            'value'             => 'yes',
            'label'             => lang('vdo_embed_opt1'),
            'checked'           => $default['allow_embedding'] ?? 'no',
            'db_field'          => 'allow_embedding',
            'required'          => 'no',
            'validate_function' => 'yes_or_no'
        ];

        if (config('use_backdrop_as_default_thumb') == 'allowed') {
            $fields['use_backdrop_as_default_thumb'] = [
                'type'              => 'checkboxv2',
                'name'              => 'use_backdrop_as_default_thumb',
                'value'             => 'yes',
                'label'             => lang('use_backdrop_as_default_thumb'),
                'checked'           => $default['use_backdrop_as_default_thumb'] ?? 'no',
                'db_field'          => 'use_backdrop_as_default_thumb',
                'required'          => 'no',
                'validate_function' => 'yes_or_no'
            ];
        }

        return $fields;
    }

    /**
     * FUNCTION USED TO LOAD DATE AND LOCATION OPTION OF UPLOAD FORM
     * - day - month - year
     * - country
     * - city
     *
     * @param null $default
     *
     * @return array
     * @throws Exception
     */
    function loadLocationFields($default = null): array
    {
        if ($default == null) {
            $default = $_POST;
        }

        $date_recorded = date(config('date_format'), time());
        if (isset($default['datecreated'])) {
            $date_recorded = $default['datecreated'];
        }
        $fields = [];

        if (config('enable_country_video_field') == 'yes') {
            $fields['country'] = [
                'title'         => lang('country'),
                'type'          => 'dropdown',
                'name'          => 'country',
                'id'            => 'country',
                'value'         => ClipBucket::getInstance()->get_countries(),
                'checked'       => $default['country'],
                'db_field'      => 'country',
                'required'      => 'no',
                'default_value' => ''
            ];
        }
        if (config('enable_location_video_field') == 'yes') {
            $fields['location'] =  [
                'title'         => lang('location'),
                'type'          => 'textfield',
                'name'          => 'location',
                'id'            => 'location',
                'value'         => $default['location'],
                'hint_2'        => lang('vdo_add_eg'),
                'db_field'      => 'location',
                'required'      => 'no',
                'default_value' => ''
            ];
        }
        if (config('enable_recorded_date_video_field') == 'yes') {
            $fields['date_recorded'] = [
                'title'             => 'Date Recorded',
                'type'              => 'textfield',
                'name'              => 'datecreated',
                'id'                => 'datecreated',
                'class'             => 'date_field',
                'anchor_after'      => 'date_picker',
                'value'             => $date_recorded,
                'db_field'          => 'datecreated',
                'required'          => 'no',
                'default_value'     => '',
                'validate_function' => 'datecreated'
            ];
        }
        return $fields;
    }

    /**
     * Video Key Gen
     * * it is use to generate video key
     * @throws Exception
     */
    function video_keygen(): string
    {
        $char_list = 'ABDGHKMNORSUXWY';
        $char_list .= '123456789';
        while (1) {
            $vkey = '';
            srand((double)microtime() * 1000000);
            for ($i = 0; $i < 12; $i++) {
                $vkey .= substr($char_list, (rand() % (strlen($char_list))), 1);
            }

            if (!vkey_exists($vkey)) {
                break;
            }
        }

        return $vkey;
    }

    /**
     * Function used to load upload form
     */
    function get_upload_options(): array
    {
        return ClipBucket::getInstance()->upload_opt_list;
    }

    /**
     * Function used to perform some actions , after video is upload
     * @param int $vid Videoid
     */
    function do_after_video_upload($vid): void
    {
        foreach ($this->actions_after_video_upload as $funcs) {
            if (function_exists($funcs)) {
                $funcs($vid);
            }
        }
    }

    /**
     * Function used to load custom upload fields
     *
     * @param      $data
     * @param bool $ck_display_admin
     *
     * @return array
     */
    function load_custom_upload_fields($data, bool $ck_display_admin): array
    {
        $array = $this->custom_upload_fields;
        $new_array = [];
        foreach ($array as $key => $fields) {
            $ok = 'yes';
            if ($ck_display_admin && $fields['display_admin'] == 'no_display') {
                $ok = 'no';
            }

            if ($ok == 'yes') {
                if (!$fields['value']) {
                    $fields['value'] = $data[$fields['db_field']];
                }
                $new_array[$key] = $fields;
            }
        }

        return $new_array;
    }

    /**
     * Function used to load custom form fields
     *
     * @param      $data
     * @param bool $insertion
     * @param bool $group_based
     * @param bool $user
     *
     * @return array : { array } { $new_array } { an array with all custom fields }
     * { $new_array } { an array with all custom fields }
     */
    function load_custom_form_fields($data, $insertion = false, $group_based = false, $user = false)
    {
        if (!$group_based) {
            if (function_exists('pull_custom_fields')) {
                if ($user) {
                    $array = pull_custom_fields('signup');
                } else {
                    $array = pull_custom_fields('video');
                }
            }
            $cleaned = [];

            if (!$insertion) {
                foreach ($array as $key => $field) {
                    $cleaned[$key]['title'] = $field['custom_field_title'];
                    $cleaned[$key]['type'] = $field['custom_field_type'];
                    $cleaned[$key]['name'] = 'cfld_' . $field['custom_field_name'];
                    $cleaned[$key]['value'] = $field['custom_field_value'];
                    $cleaned[$key]['db_field'] = 'cfld_' . $field['custom_field_name'];
                }
            } else {
                foreach ($array as $key => $field) {
                    $cleaned[$field['custom_field_name']]['title'] = $field['custom_field_title'];
                    $cleaned[$field['custom_field_name']]['type'] = $field['custom_field_type'];
                    $cleaned[$field['custom_field_name']]['name'] = 'cfld_' . $field['custom_field_name'];
                    $cleaned[$field['custom_field_name']]['value'] = $field['custom_field_value'];
                    $cleaned[$field['custom_field_name']]['db_field'] = 'cfld_' . $field['custom_field_name'];
                }
            }
            foreach ($cleaned as $key => $fields) {
                if ($data[$fields['db_field']]) {
                    $value = $data[$fields['db_field']];
                } elseif ($data[$fields['name']]) {
                    $value = $data[$fields['name']];
                }
                if ($fields['type'] == 'radiobutton' || $fields['type'] == 'checkbox' || $fields['type'] == 'dropdown') {
                    $fields['checked'] = $value;
                }

                $new_array[$key] = $fields;
            }
            return $new_array;
        }
        return $this->custom_form_fields_groups;
    }


    /**
     * function used to upload user avatar and or background
     *
     * @param string $type
     * @param        $file
     * @param        $uid
     *
     * @return string|bool
     * @throws Exception
     */
    function upload_user_file(string $type, $file, $uid)
    {
        if (empty($file['tmp_name'])) {
            e(lang('please_select_img_file'));
            return false;
        }
        $av_details = getimagesize($file['tmp_name']);

        if (!userquery::getInstance()->user_exists($uid)) {
            e(lang('user_doesnt_exist'));
            return false;
        }

        if ($file['size'] / 1024 / 1024 > Photo::getMaxAllowedSize()) {
            e(lang('file_size_exceeds', Photo::getMaxAllowedSize()));
            return false;
        }
        switch ($type) {
            case 'avatar':
                if ($av_details[0] > config('max_profile_pic_width')) {
                    e(lang('file_width_exceeds', config('max_profile_pic_width')));
                    return false;
                }
            case 'background':
                if ($av_details[0] > config('max_bg_width')) {
                    e(lang('file_width_exceeds', config('max_bg_width')));
                    return false;
                }
        }
        if (!file_exists($file['tmp_name'])) {
            e(lang('class_error_occured'));
            return false;
        }

        $ext = getExtMimeType($file['tmp_name']);
        if (!Photo::ValidateImage($file['tmp_name'])) {
            e(lang('Invalid file type'));
            @unlink($file['tmp_name']);
            return false;
        }
        $file_name = $uid . '.' . $ext;
        $file_path = DirPath::get('avatars') . $file_name;
        if (move_uploaded_file($file['tmp_name'], $file_path)) {
            $small_size = DirPath::get('avatars') . $uid . '-small.' . $ext;
            CBPhotos::getInstance()->createImage($file_path, $file_path, $ext, AVATAR_SIZE, AVATAR_SIZE);
            CBPhotos::getInstance()->createImage($file_path, $small_size, $ext, AVATAR_SMALL_SIZE, AVATAR_SMALL_SIZE);
            insert_log($type . '_upload', [
                'action_obj_id' => $uid,
                'success'       => 'yes'
            ]);
            return $file_name;
        }
        e(lang('class_error_occured'));
        return false;
    }

    /**
     * load_video_fields
     *
     * @param array $input default values for all videos
     * @return array of video fields
     *
     * Function used to load Video fields
     * in clipbucket v2.5 , video fields are loaded in form of groups arrays
     * each group has it name and fields wrapped in array
     * and that array will be part of video fields
     * @throws Exception
     */
    function load_video_fields($input=null): array
    {
        $fields = [
            [
                'group_id'   => 'required_fields',
                'fields'     => $this->loadRequiredFields($input)
            ],
            [
                'group_name' => lang('vdo_share_opt'),
                'group_id'   => 'sharing_fields',
                'fields'     => $this->loadOptionFields($input)
            ],
            [
                'group_name' => lang('date_recorded_location'),
                'group_id'   => 'date_location_fields',
                'fields'     => $this->loadLocationFields($input)
            ]
        ];

        //Adding Custom Fields
        $custom_fields = $this->load_custom_form_fields($input, false);

        if ($custom_fields) {
            $more_fields_group = [
                'group_name' => lang('more_fields'),
                'group_id'   => 'custom_fields',
                'fields'     => $custom_fields
            ];
        }

        //Adding Custom Fields With Groups
        $custom_fields_with_group = $this->load_custom_form_fields($input, true);

        //Finally putting them together in their main array called $fields
        if ($custom_fields_with_group) {
            $custFieldGroups = $custom_fields_with_group;

            foreach ($custFieldGroups as $gKey => $fieldGroup) {
                foreach ($fieldGroup['fields'] as $mainKey => $nField) {
                    $updatedNewFields[$mainKey] = $nField;
                    if ($input[$nField['db_field']]) {
                        $value = $input[$nField['db_field']];
                    } elseif ($input[$nField['name']]) {
                        $value = $input[$nField['name']];
                    }

                    if ($nField['type'] == 'radiobutton' || $nField['type'] == 'checkbox' || $nField['type'] == 'dropdown') {
                        $updatedNewFields[$mainKey]['checked'] = $value;
                    } else {
                        $updatedNewFields[$mainKey]['value'] = $value;
                    }
                }

                $fieldGroup['fields'] = $updatedNewFields;
                $group_id = $fieldGroup['group_id'];

                foreach ($fields as $key => $field) {
                    if ($field['group_id'] == $group_id) {
                        $inputFields = $field['fields'];
                        //Setting field values
                        $newFields = $fieldGroup['fields'];
                        $mergeField = array_merge($inputFields, $newFields);

                        //Finally Updating array
                        $newGroupArray = [
                            'group_name' => $field['group_name'],
                            'group_id'   => $field['group_id'],
                            'fields'     => $mergeField
                        ];

                        $fields[$key] = $newGroupArray;

                        $matched = true;
                        break;
                    }
                    $matched = false;
                }

                if (!$matched) {
                    $fields[] = $fieldGroup;
                }
            }
        }

        if ($more_fields_group) {
            $fields[] = $more_fields_group;
        }

        return $fields;
    }

    /**
     * @param $video
     * @return string[]
     * @throws Exception
     */
    public static function displayVideoThumbsForm($video, $is_from_upload = false): array
    {
        assign('v', $video);
        assign('is_from_upload', $is_from_upload);
        assign('cache_key', Video::getInstance()->getVideoCacheKey($video['last_modified'] ?? ''));
        if ($video['status'] != 'Waiting') {
            $vidthumbs= VideoThumbs::getAllThumbFiles($video['videoid'], '168','105',type: 'thumbnail', is_auto: true, return_with_num: true) ?: [ VideoThumbs::getDefaultMissingThumb(return_with_num: true)];
            $vidthumbs_custom = VideoThumbs::getAllThumbFiles($video['videoid'], '168','105',type: 'thumbnail', is_auto: false, return_with_num: true);
        } elseif (empty($is_from_upload)) {
            $vidthumbs = [ VideoThumbs::getDefaultMissingThumb(return_with_num: true)];
            $vidthumbs_custom =[];
        } else {
            $vidthumbs = [];
            $vidthumbs_custom = VideoThumbs::getAllThumbFiles($video['videoid'], '168','105',type: 'thumbnail', is_auto: false, return_with_num: true);
        }
        assign('vidthumbs', $vidthumbs);
        assign('vidthumbs_custom', $vidthumbs_custom);
        if( config('enable_video_poster') == 'yes' ) {
            assign('vidthumbs_poster', VideoThumbs::getAllThumbFiles($video['videoid'], 90,140,type: 'poster', return_with_num: true));
        }

        if( config('enable_video_backdrop') == 'yes' ) {
            assign('vidthumbs_backdrop', VideoThumbs::getAllThumbFiles($video['videoid'], 168,105,type: 'backdrop', return_with_num: true));
        }
        $videoFields = Upload::getInstance()->load_video_fields($video);
        assign('sharingOptions', $videoFields[1]);
        return [
            'thumbs' =>getTemplate('blocks/videos/thumb_form.html'),
            'posters' =>getTemplate('blocks/videos/poster_form.html'),
            'backdrops' =>getTemplate('blocks/videos/backdrop_form.html')
        ];
    }
}
