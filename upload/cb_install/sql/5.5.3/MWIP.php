<?php

namespace V5_5_3;

require_once \DirPath::get('classes') . DIRECTORY_SEPARATOR . 'migration' . DIRECTORY_SEPARATOR . 'migration.class.php';

class MWIP extends \Migration
{
    /**
     * @throws \Exception
     */
    public function start()
    {
        $languages = self::req('SELECT language_id FROM `{tbl_prefix}languages` WHERE language_code = \'en\'');
        $defaults = self::req('SELECT language_id FROM `{tbl_prefix}languages` WHERE language_default = \'yes\'');
        if (count($languages) !== 1 || count($defaults) !== 1) {
            e('The English language and a single default language are required to migrate email translations.');
            return;
        }
        $english = (int)$languages[0]['language_id'];

        self::query('CREATE TABLE IF NOT EXISTS `{tbl_prefix}email_template_translations` (
            id_email_template INT NOT NULL,
            id_language INT(9) NOT NULL,
            content TEXT,
            content_txt TEXT,
            PRIMARY KEY (id_email_template, id_language),
            KEY (id_language),
            FOREIGN KEY (id_email_template) REFERENCES `{tbl_prefix}email_template` (id_email_template) ON DELETE NO ACTION,
            FOREIGN KEY (id_language) REFERENCES `{tbl_prefix}languages` (language_id) ON DELETE NO ACTION
        )');

        self::query('CREATE TABLE IF NOT EXISTS `{tbl_prefix}email_translations` (
            id_email INT NOT NULL,
            id_language INT(9) NOT NULL,
            title VARCHAR(256),
            content TEXT,
            content_txt TEXT,
            PRIMARY KEY (id_email, id_language),
            KEY (id_language),
            FOREIGN KEY (id_email) REFERENCES `{tbl_prefix}email` (id_email) ON DELETE NO ACTION,
            FOREIGN KEY (id_language) REFERENCES `{tbl_prefix}languages` (language_id) ON DELETE NO ACTION
        )');
        self::alterTable('ALTER TABLE `{tbl_prefix}user_profile` ADD COLUMN `selected_language` INT(9) DEFAULT NULL', [], [
            'table'  => 'user_profile',
            'column' => 'selected_language'
        ]);
        self::alterTable('ALTER TABLE `{tbl_prefix}user_profile`
            ADD CONSTRAINT `user_profile_selected_language_ibfk_1` FOREIGN KEY (selected_language) REFERENCES `{tbl_prefix}languages` (language_id) ON DELETE NO ACTION', [
            'table'  => 'user_profile',
            'column' => 'selected_language'
        ], [
            'constraint' => [
                'type' => 'FOREIGN KEY',
                'name' => 'user_profile_selected_language_ibfk_1'
            ]
        ]);
        self::query('UPDATE `{tbl_prefix}user_profile` SET selected_language = ' . (int)$defaults[0]['language_id'] . ' WHERE selected_language IS NULL');

        $source_columns = [
            'email_template' => ['content_txt', 'content'],
            'email'          => ['content_txt', 'content', 'title']
        ];
        foreach ($source_columns as $table => $columns) {
            $fields = self::req('SHOW COLUMNS FROM `{tbl_prefix}' . $table . '`');
            $columns = array_intersect($columns, array_column($fields, 'Field'));
            if (!$columns) {
                continue;
            }

            $id = 'id_' . $table;
            $values = [];
            $differences = [];
            foreach ($columns as $column) {
                $values[] = 'source.`' . $column . '`';
                $differences[] = '(source.`' . $column . '` IS NULL) != (translation.`' . $column . '` IS NULL)
                    OR IFNULL(BINARY source.`' . $column . '`, \'\') != IFNULL(BINARY translation.`' . $column . '`, \'\')';
            }

            $from = ' FROM `{tbl_prefix}' . $table . '` AS source
                LEFT JOIN `{tbl_prefix}' . $table . '_translations` AS translation
                    ON translation.' . $id . ' = source.' . $id . ' AND translation.id_language = ' . $english . '
                WHERE translation.' . $id . ' IS NULL';
            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}' . $table . '_translations`
                    (' . $id . ', id_language, `' . implode('`, `', $columns) . '`)
                SELECT source.' . $id . ', ' . $english . ', ' . implode(', ', $values) . $from, [
                'table'   => $table,
                'columns' => $columns
            ]);

            $check = self::req('SELECT COUNT(*) AS mismatches' . $from . ' OR ' . implode(' OR ', $differences));
            if (!$check || (int)$check[0]['mismatches'] !== 0) {
                e('Unable to verify the English translations for ' . $table . '. The source columns were preserved.');
                return;
            }

            foreach ($columns as $column) {
                self::alterTable('ALTER TABLE `{tbl_prefix}' . $table . '` DROP COLUMN `' . $column . '`', [
                    'table'  => $table,
                    'column' => $column
                ]);
            }
        }

        $french_languages = self::req('SELECT language_id FROM `{tbl_prefix}languages` WHERE language_code = \'fr\'');
        if (count($french_languages) === 1) {
            $french = (int)$french_languages[0]['language_id'];

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_template_translations` (id_email_template, id_language, content, content_txt)
                    SELECT template.id_email_template, ' . $french . ', REPLACE(translation.content, \'maintained by\', \'maintenu par\'), translation.content_txt
                    FROM `{tbl_prefix}email_template` AS template
                    INNER JOIN `{tbl_prefix}email_template_translations` AS translation ON translation.id_email_template = template.id_email_template
                    WHERE template.code = \'main\' AND translation.id_language = ' . $english, [
                'table' => 'email_template_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] {{sender_username}} souhaite partager une vidéo avec vous\', \'<b>{{sender_username}}</b> souhaite partager une vidéo avec vous :

    <div style="text-align:center;margin-top:10px;margin-bottom:10px;">
        <a href="{{video_link}}">
            <img src="{{video_thumb}}" title="{{video_title}}" alt="Miniature de la vidéo"><br/>
            {{video_title}}
        </a>
    </div>

    <div style="margin-bottom:10px;">
        <b>Description de la vidéo</b> : <br/>
        {{video_description}}
    </div>

    <div style="margin-bottom:10px;">
        <b>Message personnel</b> : <br/>
        {{sender_message}}
    </div>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'share_video\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] {{sender_username}} souhaite partager une photo avec vous\', \'<b>{{sender_username}}</b> souhaite partager une photo avec vous :

    <div style="text-align:center;margin-top:10px;margin-bottom:10px;">
        <a href="{{photo_link}}">
            <img src="{{photo_thumb}}" title="{{photo_title}}" alt="Miniature de la photo"><br/>
            {{photo_title}}
        </a>
    </div>

    <div style="margin-bottom:10px;">
        <b>Description de la photo</b> : <br/>
        {{photo_description}}
    </div>

    <div style="margin-bottom:10px;">
        <b>Message personnel</b> : <br/>
        {{sender_message}}
    </div>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'share_photo\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] {{sender_username}} souhaite partager une collection avec vous\', \'<b>{{sender_username}}</b> souhaite partager une collection ({{collection_type}}) avec vous :

    <div style="text-align:center;margin-top:10px;margin-bottom:10px;">
        <a href="{{collection_link}}">
            <img src="{{collection_thumb}}" title="{{collection_title}}" alt="Miniature de la collection"><br/>
            {{collection_title}}
        </a>
    </div>

    <div style="margin-bottom:10px;">
        <b>Description de la collection</b> : <br/>
        {{collection_description}}
    </div>

    <div style="margin-bottom:10px;">
        <b>Message personnel</b> : <br/>
        {{sender_message}}
    </div>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'share_collection\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Vérification de votre adresse e-mail\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    Merci de vous être inscrit sur <a href="{{baseurl}}">{{website_title}}</a> !<br/>
    Pour confirmer votre adresse e-mail, <a href="{{baseurl}}activation.php?av_username={{user_username}}&avcode={{avcode}}">cliquez ici</a>.
    <br/><br/>
    Si le lien ne fonctionne pas, rendez-vous sur <a href="{{baseurl}}activation.php">{{baseurl}}activation.php</a><br/>
    Utilisez votre code d’activation : <b>{{avcode}}</b>
    <br/>Ce code expire dans 15 minutes.<br/><br/>
    Bienvenue parmi nous !\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'verify_account\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] {{sender_username}} vous a envoyé un message privé\', \'Bonjour {{user_username}},
    <br/><br/>
    <b>{{sender_username}}</b> vous a envoyé un message privé :
    <hr/>
    Objet : <i>{{subject}}</i><br/>
    "{{sender_message}}"
    <hr/>
    <a href="{{message_link}}">Consulter ma boîte de réception</a>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'private_message\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Bienvenue !\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    Bienvenue sur <a href="{{baseurl}}">{{website_title}}</a> !\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'welcome_message\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Réinitialisation de votre mot de passe\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    Vous avez demandé à réinitialiser votre mot de passe. Pour choisir un nouveau mot de passe, suivez ce lien : <br/>
    <a href="{{reset_password_link}}">Réinitialiser mon mot de passe</a>
    <hr/>
    <br/>
    Si le lien ne fonctionne pas, rendez-vous sur <a href="{{baseurl}}forgot.php?mode=reset_pass">{{baseurl}}forgot.php</a><br/>
    Utilisez votre code d’activation : <b>{{avcode}}</b>
    <br/>
    Ce code expire dans 15 minutes.
    <br/><br/>
    <div style="text-align:center;font-weight:bold;">
    Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.
    </div>
    <hr/>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'password_reset_request\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Votre nom d’utilisateur\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    Voici votre nom d’utilisateur : <b>{{user_username}}</b>.\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'forgot_username_request\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Demande d\'\'amis de {{sender_username}}\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    <a href="{{profile_link}}"><b>{{sender_username}}</b></a> vous a envoyé une demande d\'\'amis.<br/>
    <hr/>
    <div style="text-align:center;">
    <a href="{{profile_link}}">Voir son profil</a><br/><br/>
    <a href="{{request_link}}">Répondre à la demande d\'\'amis</a>
    </div>
    <hr/>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'friend_request\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Demande d\'\'amis acceptée\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    <a href="{{profile_link}}" title="{{sender_username}}">{{sender_username}}</a> a accepté votre demande d\'\'amis !<br/>
    <hr/>
    <div style="text-align:center;">
    <a href="{{profile_link}}">Voir le profil de {{sender_username}}</a>
    </div>
    <hr/>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'friend_confirmation\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Formulaire de contact\', \'<b>Nom</b> : {{sender_username}}<br/>
    <b>Adresse e-mail</b> : {{sender_email}}<br/>
    <b>Motif</b> : {{subject}}
    <hr/>
    <b>Message</b> :<br/>
    {{sender_message}}
    <hr/>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'contact_form\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Votre vidéo a été activée\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>

    Votre vidéo <a href="{{video_link}}" title="{{video_title}}">{{video_title}}</a> a été vérifiée et activée par notre équipe. Merci de l’avoir partagée !<br/>
    <a href="{{video_link}}"><b>Voir la vidéo</b></a>.\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'video_activation\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] {{sender_username}} a laissé un commentaire sur {{subject}}\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    {{sender_username}} a laissé un commentaire sur {{object}} : <br/>
    "{{sender_message}}"
    <hr/>
    <div style="text-align:center;">
    <a href="{{comment_link}}">Voir le commentaire</a>
    </div>
    <hr/>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'user_comment\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] {{sender_username}} a répondu à votre commentaire\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    {{sender_username}} a répondu à votre commentaire : <br/>
    "{{sender_message}}"
    <hr/>
    <div style="text-align:center;">
    <a href="{{comment_link}}">Voir le commentaire</a>
    </div>
    <hr/>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'user_reply\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] {{sender_username}} vient de publier une nouvelle vidéo\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    {{sender_username}} vient de publier une nouvelle vidéo !
    <br/><br/>
    <div style="text-align:center;">
    <a href="{{video_link}}" title="{{video_title}}">
            <img src="{{video_thumb}}" border="0" height="90" width="120"><br/>
             {{video_title}}
    </a>
    </div>
    <br/>
    Description de la vidéo : {{video_description}}

    <hr/>
    <i>Vous recevez cet e-mail en raison de votre abonnement à {{sender_username}}. Vous pouvez gérer vos abonnements depuis votre compte.</i>
    <hr/>\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'video_subscription\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Activation de votre compte\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    Pour activer votre compte, <a href="{{baseurl}}activation.php?av_username={{user_username}}&avcode={{avcode}}">cliquez ici</a>.
    <br/><br/>
    Si le lien ne fonctionne pas, rendez-vous sur <a href="{{baseurl}}activation.php">{{baseurl}}activation.php</a><br/>
    Utilisez votre code d’activation : <b>{{avcode}}</b>
    <br/>
    Ce code expire dans 15 minutes.
    <br/><br/>
    Bienvenue parmi nous !\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'avcode_request\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Vérification de votre adresse e-mail\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    Pour confirmer votre adresse e-mail, <a href="{{baseurl}}email_confirm.php?mode=email_confirm&av_username={{user_username}}&avcode={{avcode}}">cliquez ici</a>.
    <br/><br/>
    Si le lien ne fonctionne pas, rendez-vous sur <a href="{{baseurl}}email_confirm.php">{{baseurl}}email_confirm.php</a><br/>
Utilisez votre code d’activation : <b>{{avcode}}</b>
<br/>Ce code expire dans 15 minutes.<br/><br/>
Bonne journée !\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'verify_email\'', [
                'table' => 'email_translations'
            ]);

            self::constrainedQuery('INSERT IGNORE INTO `{tbl_prefix}email_translations` (id_email, id_language, title, content, content_txt)
                    SELECT email.id_email, ' . $french . ', \'[{{website_title}}] Authentification\', \'Bonjour <b>{{user_username}}</b>,
    <br/><br/>
    Voici votre code d’authentification : <b>{{mfa_code}}</b>

    <br/><br/>
    Bonne journée !\', \'\'
                    FROM `{tbl_prefix}email` AS email
                    WHERE email.code = \'mfa_code\'', [
                'table' => 'email_translations'
            ]);
        }

        self::generateTranslation('email_translation_requires_field', [
            'fr' => 'La traduction pour %s doit contenir au moins un champ.',
            'en' => 'The translation for %s must contain at least one field.'
        ]);
        self::generateTranslation('email_translation_unavailable', [
            'fr' => 'Aucune traduction commune à cet e-mail et à son modèle n’est disponible.',
            'en' => 'No matching email and template translation is available.'
        ]);
        self::generateTranslation('email_language_in_use', [
            'fr' => 'Cette langue est encore référencée et ne peut pas être supprimée.',
            'en' => 'This language is still referenced and cannot be deleted.'
        ]);
        self::generateTranslation('email_txt_fallback', [
            'fr' => 'Si la version texte est vide, elle est générée à partir du HTML disponible.',
            'en' => 'When the text version is empty, it is generated from the HTML when available.'
        ]);
        self::generateTranslation('email_template_requires_content_variable', [
            'fr' => 'Chaque format renseigné du modèle doit contenir {{email_content}}.',
            'en' => 'Each non-empty template format must contain {{email_content}}.'
        ]);
        self::generateTranslation('email_add_translation', [
            'fr' => 'Ajouter une nouvelle traduction',
            'en' => 'Add a new translation'
        ]);
        self::generateTranslation('email_template_translation_empty', [
            'fr' => 'Le modèle de cet e-mail est vide dans cette langue.',
            'en' => 'This email’s template is empty in this language.'
        ]);
        self::generateTranslation('email_tester_language_unavailable', [
            'fr' => 'Traduction non disponible',
            'en' => 'Translation unavailable'
        ]);
    }
}
