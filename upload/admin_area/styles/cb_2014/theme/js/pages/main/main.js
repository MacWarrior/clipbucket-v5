function display_tab(divId) {
    $('ul.nav-tabs:not(.resolutions,.interfaces) li').removeClass('active');
    $('ul.nav-tabs:not(.resolutions,.interfaces) li > a[href=\'' + divId + '\'').parent().addClass('active');
    $('div.tab-content div:not(.resolutions,.interfaces)').removeClass('active');
    $(divId).addClass('active');
    setHash(divId);
}

function setHash(hash) {
    window.location.hash = hash;
    $("#main_form").attr("action", hash);
}

$(document).ready(function () {
    if (window.location.hash === '') {
        setHash($('ul.nav-tabs:not(.resolutions) li:first a').attr('href'));
    } else {
        display_tab(window.location.hash);
    }

    $('ul.nav-tabs:not(.resolutions) li a').click(function () {
        setHash($(this).attr('href'));
    });

    // Hack : Bootstrap 3.X won't work with tabs in tabs
    $('ul.nav-tabs.resolutions a').click(function () {
        if (!$(this).parent().hasClass('active')) {
            let href = $(this).attr('href');
            $('#' + href).addClass('active').siblings().removeClass('active');
        }
    });
    $('ul.nav-pills.interfaces a').click(function () {
        if (!$(this).parent().hasClass('active')) {
            let href = $(this).attr('href');
            $('#' + href).addClass('active').siblings().removeClass('active');
        }
    });

    $("#mail_type").change(function () {
        if ($(this).val() === 'mail') {
            $('.config_smtp').hide();
        } else {
            if ($("#smtp_auth:checked").length === 0) {
                $('.config_smtp:not(.config_smtp_auth)').show();
            } else {
                $('.config_smtp').show();
            }
        }
    });

    const autoDisabled = [
        'video'
        ,'photo'
        ,'channel'
        ,'collection'
    ];

    autoDisabled.forEach(function (elem) {
        $('#display_'+elem+'_comments').change(function () {
            let parent = $('#'+elem+'_comments');
            if (!$(this).prop('checked')) {
                parent.prop('checked',false).prop('disabled',true);
            } else {
                parent.prop('disabled',false);
            }
        });
    });

    $("#smtp_auth").change(function () {
        if ($("#smtp_auth:checked").length === 1) {
            $('.config_smtp_auth').show();
        } else {
            $('.config_smtp_auth').hide();
        }
    });

    $("input[name='conversion_type']").change(function () {
        let inputs_mp4 = ['stay_mp4', 'keep_audio_tracks', 'keep_subtitles'];
        if (this.value === 'mp4') {
            inputs_mp4.forEach(function (input) {
                $('#' + input).prop('disabled', false);
                $('#' + input + '_hidden').prop('disabled', true);
            });
        } else {
            inputs_mp4.forEach(function (input) {
                $('#' + input).prop('disabled', true);
                $('#' + input + '_hidden').prop('disabled', false);
            });
        }
    });

    $('#discord_error_log').change(function () {
        let parent = $('#discord_webhook_url');
        if (!$(this).prop('checked')) {
            parent.prop('disabled',true);
        } else {
            parent.prop('disabled',false);
        }
    });
    $('#enable_tmdb').change(function () {
        let button = $('#tmdb_token_test');
        if (!$(this).prop('checked')) {
            button.addClass('disabled');
        } else {
            button.removeClass('disabled').attr('title','');
        }
    });

    $('#tmdb_token').keyup(function(){
        $('#tmdb_token_test').removeClass('glyphicon-ok glyphicon-remove').addClass('glyphicon-refresh');
    });

    $('#tmdb_token_test').click(function (e) {
        if( $(this).hasClass('disabled') ){
            return;
        }
        e.preventDefault();
        $.ajax({
            url: admin_url + 'actions/tmdb_test.php',
            type: "POST",
            data: {token: $('#tmdb_token').val()},
            dataType: 'json',
            beforeSend : function(){
                $('#tmdb_token_test').removeClass('glyphicon-ok glyphicon-remove glyphicon-refresh').html(loading_img);
            },
            success: function (result) {
                if( result['msg'] === 'OK' ){
                    $('#tmdb_token_test').html('').removeClass('glyphicon-remove glyphicon-refresh').addClass('glyphicon-ok');
                } else {
                    $('#tmdb_token_test').html('').removeClass('glyphicon-refresh glyphicon-ok').addClass('glyphicon-remove');
                }
            }
        });
    });

    $.each({
        'enable_video_genre': 'tmdb_get_genre'
        , 'enable_video_actor': 'tmdb_get_actors'
        , 'enable_video_producer': 'tmdb_get_producer'
        , 'enable_video_executive_producer': 'tmdb_get_executive_producer'
        , 'enable_video_director': 'tmdb_get_director'
        , 'enable_video_crew': 'tmdb_get_crew'
        , 'enable_video_poster': 'tmdb_get_poster'
        , 'enable_video_backdrop': ['tmdb_get_backdrop', 'use_backdrop_as_default_thumb']
        , 'enable_tmdb': 'tmdb_token'
        , 'enable_tmdb_mature_content': 'tmdb_mature_content_age'
        , 'control_bar_logo' : ['player_logo_url','upload_player-logo']
        , 'keep_ratio_photo': 'ratio_photo'
        , 'enable_profiling' : ['profiling_db_host','profiling_db_name','profiling_db_user','profiling_db_password','profiling_db_port']
        , 'enable_external_rate_field' : 'enable_external_rate_from_tmdb'
        , 'enable_external_ratings_field' : 'enable_external_ratings_from_tmdb'
        , 'enable_video_categories_as_submenu' : 'enable_all_categ_for_video'
        , 'enable_photo_categories_as_submenu' : 'enable_all_categ_for_photo'
        , 'enable_collection_categories_as_submenu' : 'enable_all_categ_for_collection'
        , 'enable_channel_categories_as_submenu' : 'enable_all_categ_for_channel'
        , 'enable_theater_mode' : 'remember_theater_mode'

    }, function (index, value) {

        $('#'+index).on('change',function () {
            const input_to_disable = Array.isArray(value) ? value : [value];
            const initial_input = $(this)
            $(input_to_disable).each( function( index, elem) {
                if (initial_input.prop('checked')) {
                    $('#' + elem).prop('disabled', false).attr('title', '');
                    $('#' + elem + '_hidden').prop('disabled', true);
                } else {
                    $('#' + elem).prop('disabled', true);
                    $('#' + elem + '_hidden').prop('disabled', false);
                }
            })
        })
    });

    function copyTextToClipboard(text) {
        var textArea = document.createElement("textarea");

        // Place in the top-left corner of screen regardless of scroll position.
        textArea.style.position = 'fixed';
        textArea.style.top = 0;
        textArea.style.left = 0;

        // Ensure it has a small width and height. Setting to 1px / 1em
        // doesn't work as this gives a negative w/h on some browsers.
        textArea.style.width = '2em';
        textArea.style.height = '2em';

        // We don't need padding, reducing the size if it does flash render.
        textArea.style.padding = 0;

        // Clean up any borders.
        textArea.style.border = 'none';
        textArea.style.outline = 'none';
        textArea.style.boxShadow = 'none';

        // Avoid flash of the white box if rendered for any reason.
        textArea.style.background = 'transparent';

        textArea.value = text;

        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();

        try {
            var successful = document.execCommand('copy');
            var msg = successful ? 'successful' : 'unsuccessful';
            console.log('Copying text command was ' + msg);
        } catch (err) {
            console.log('Oops, unable to copy');
        }

        document.body.removeChild(textArea);
    }

    $('#automate_launch_mode').change(function(){
        if($(this).val() === 'crontab') {
            $('#crontab_details_block').show();
        } else {
            $('#crontab_details_block').hide();
        }
    });
    $('#automate_launch_mode').change();

    $('.btn_copy_clipboard').click(function(event){
       let value = $(this).closest('.input-group').find('input').val();
        copyTextToClipboard(value);

        const messageDiv = document.getElementById('floatingMessage');
        let timeout;

        // Positionner le div à côté de la souris
        messageDiv.style.left = event.pageX + 10 + 'px';
        messageDiv.style.top = event.pageY + 10 + 'px';

        // Afficher le message
        messageDiv.style.display = 'block';

        // Réinitialiser le timeout à chaque mouvement
        clearTimeout(timeout);
        timeout = setTimeout(function() {
            messageDiv.style.display = 'none';
        }, 300);

    });

    var select_timezone = $('.check_timezone');
    if (select_timezone.length > 0) {
        select_timezone.on('change', function (event) {
            $('.btn-primary').prop('disabled', true);
            $('.alert-dismissable').remove();
            $(select_timezone).removeClass('has-error');
            $('#spinner-content').show();
            $.post(admin_url + 'actions/timezone_check.php',{timezone: $(this).val()} ,function(data) {
                if (data.success) {
                    $('.btn-primary').prop('disabled', false);
                } else {
                    $(select_timezone).addClass('has-error');
                    $(".page-content").prepend(data.msg);
                    $('.btn-primary').prop('disabled', true);
                }
                $('#spinner-content').hide();
            }, 'JSON');
        });
    }

    $('#timezone').select2();

    $('input[name^="gen_"]').on('change', function (event) {
        var elem = $(this);
        if ($('input[name^="gen_"]:checked').length < 1) {
            event.preventDefault();
            alert(lang['at_least_one_resolution']);
            elem.prop('checked', true);
        }
    });

    $('.delete_conversion_lock').on('click', function (e) {
        e.preventDefault();
        var button = $(this);
        showSpinner();
        $.post({
            url:admin_url + 'actions/conversion_delete_lock.php',
            dataType: 'json',
            success: function (response) {
                $(".page-content").prepend(response.msg);
                button.prop('disabled', true).prop('title', response.lang_title);
                hideSpinner();

            }
        })
    });

    $('#update').on('click',function (e) {
        var base_url = $('#base_url');
        if (base_url.val().trim() === '') {
            $('a[href="#config_hosting"]').trigger('click');
            base_url.trigger('focus');
        }
    });

    updateMainMenuOrder();

    $('#interfaces_main_menu .main-menus-sortable').sortable({
        items: '.main-menu-sortable',
        update: function () {
            updateMainMenuOrder();
        }
    });
    updateDisplayWhenSectionToggle();
});
function updateMainMenuOrder() {
    var section = $('#interfaces_main_menu .main-menu-order').parent()
    var sectionIds = section.find('.main-menu-sortable').map(function () {
        return $(this).data('section-id');
    }).get();
    section.find('.main-menu-order').val(sectionIds.join(','));
}

function updateDisplayWhenSectionToggle() {
    $.each([
        'videosSection'
        , 'collectionsSection'
        , 'photosSection'
        , 'channelsSection'

    ], function (index, value) {

        $('#' + value).on('change', function () {
            const type = value.match(/(\w+)sSection/)[1];
            const input_to_disable = [
                'enable_' + type + '_categories_as_submenu',
                'enable_all_categ_for_' + type
            ];
            const initial_input = $(this)
            $(input_to_disable).each(function (index, elem) {
                if (initial_input.prop('checked')) {
                    $('#' + elem).prop('disabled', false).attr('title', '');
                    $('#' + elem + '_hidden').prop('disabled', true);
                } else {
                    $('#' + elem).prop('disabled', true);
                    $('#' + elem + '_hidden').prop('disabled', false);
                }
            });
            if (!$('#videosSection').prop('checked') && !$('#photosSection').prop('checked') && $('#collectionsSection').prop('checked')) {
                $('#collectionsSection').prop('checked', false).trigger('change');
            }
            //drag menu lines to hide
            $('.main-menus-sortable li[data-section-id="' + type + '"]').toggle();
            if ($('.main-menus-sortable li:not([style*="display: none"])').length === 0) {
                $('.main-menus-sortable').parents('.row').first().hide();
            }
        });
    });
}
