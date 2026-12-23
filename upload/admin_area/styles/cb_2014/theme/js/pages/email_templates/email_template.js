$(function () {
    initListenerEmailTemplateList();
    initListenerEmailList();
    initListenerEmailTester();
});

function editEmailTemplate(id_email_template) {
    showSpinner();
    $.post({
        url: admin_url + 'actions/email_template_edit.php',
        data: {id_email_template: id_email_template},
        dataType: "json",
        success: (response) => {
            $('#email_template > .row').html(response.template);
            $('.page-content').prepend(response.msg);
            initListenerEmailTemplateEdit();
        }
    }).always(() => hideSpinner());
}

function editEmail(id_email) {
    showSpinner();
    $.post({
        url: admin_url + 'actions/email_edit.php',
        data: {id_email: id_email},
        dataType: "json",
        success: (response) => {
            $('#email > .row').html(response.template);
            $('.page-content').prepend(response.msg);
            initListenerEmailEdit();
        }
    }).always(() => hideSpinner());
}

function saveEmailTemplate(form) {
    showSpinner();
    $.post({
        url: admin_url + 'actions/email_template_save.php',
        data: form.serialize(),
        dataType: "json",
        success: (response) => {
            $('#email_template > .row').html(response.template);
            $('.page-content').prepend(response.msg);
            initListenerEmailTemplateEdit();
            updateSelect('email_id_email_template', response.email_template_list, 'email_template');
        }
    }).always(() => hideSpinner());
}

function saveEmail(form) {
    showSpinner();
    $.post({
        url: admin_url + 'actions/email_save.php',
        data: form.serialize(),
        dataType: "json",
        success: (response) => {
            $('#email > .row').html(response.template);
            $('.page-content').prepend(response.msg);
            initListenerEmailEdit();
            listEmailTemplate();
            updateSelect('select_email', response.email_list, 'email');
        }
    }).always(() => hideSpinner());
}

function deleteEmailTemplate(id_email_template) {
    showSpinner();
    $.post({
        url: admin_url + 'actions/email_template_delete.php',
        data: {id_email_template: id_email_template},
        dataType: "json",
        success: (response) => {
            $('.page-content').prepend(response.msg);
            listEmailTemplate();
            updateSelect('email_id_email_template', response.email_template_list, 'email_template');
        }
    }).always(() => hideSpinner());
}

function deleteEmail(id_email) {
    showSpinner();
    $.post({
        url: admin_url + 'actions/email_delete.php',
        data: {id_email: id_email},
        dataType: "json",
        success: (response) => {
            $('.page-content').prepend(response.msg);
            listEmail();
            listEmailTemplate();
            updateSelect('select_email', response.email_list, 'email');
        }
    }).always(() => hideSpinner());
}

function listEmailTemplate() {
    showSpinner();
    $.post({
        url: admin_url + 'actions/email_template_list.php',
        dataType: "json",
        success: (response) => {
            $('#email_template > .row').html(response.template);
            $('.page-content').prepend(response.msg);
            initListenerEmailTemplateList();
        }
    }).always(() => hideSpinner());
}

function listEmail(search) {
    showSpinner();
    $.post({
        url: admin_url + 'actions/email_list.php',
        dataType: "json",
        data: {search: search},
        success: (response) => {
            $('#email > .row').html(response.template);
            $('.page-content').prepend(response.msg);
            initListenerEmailList();
        }
    }).always(() => hideSpinner());
}

var delay = 500;

function selectEmailLanguage(flags, selected) {
    flags.attr('aria-current', 'false').find('img').removeClass('selected');
    selected.attr('aria-current', 'true').find('img').addClass('selected');
}

function initEmailTranslationEditor(form) {
    form.on('click', '.email-editor-flag', function (event) {
        event.preventDefault();
        const flag = $(this);
        selectEmailLanguage(form.find('.email-editor-flag'), flag);
        form.find('.email-translation').prop('hidden', true);
        const panel = form.find(flag.attr('href')).prop('hidden', false);
        panel.find('[data-prefill]').each(function () {
            const field = $(this);
            field.val(field.attr('data-prefill')).removeAttr('data-prefill');
        });
        panel.find('[name$="[opened]"]').val('1');
        form.find('[name="editor_language"]').val(panel.data('language'));
        refreshRenderEmail(form);
    }).on('input', '.email-translation-html, .email-translation-txt', function () {
        refreshRenderEmail(form);
    }).on('change', '#email_id_email_template', function () {
        refreshRenderEmail(form);
    });
}

function initEmailPreviewHeight(form) {
    $(form).find('textarea[data-email-preview]').each(function () {
        const preview = document.getElementById(this.dataset.emailPreview);
        this.style.height = preview.getBoundingClientRect().height + 'px';
    });
}

function initListenerEmailTemplateEdit() {
    initEmailPreviewHeight('#email_template_edit');

    $('#email_template_content').off('keyup').on('keyup', function () {
        let email_content = $(this).val();
        clearTimeout(timeout);
        timeout = setTimeout(() => {
            $.post({
                url: admin_url + 'actions/email_template_render.php',
                data: {
                    email_content: email_content
                },
                dataType: "json",
                success: (response) => {
                    $('#render').html(response.email_render);
                }
            });
        }, delay);
    });

    const form = $('#email_template_edit');
    initEmailTranslationEditor(form);
    form.on('submit', function (event) {
        event.preventDefault();
        saveEmailTemplate(form);
    });

    $('.back_to_template_list').on('click', () => {
        listEmailTemplate();
    });
}

function initListenerEmailTemplateList() {
    $('.add_new_email_template_list').on('click', () => {
        editEmailTemplate();
    });
    $('input[name="make_default"]').change(async function (e) {
        $('input[name="make_default"]').not(this).prop('checked', false);
        var change_all = await new Promise((complete, failed) => {
            $('#confirm-default-all').modal();
            $('#confirmYes').off('click').on('click', () => {
                $('#confirm-default-all').modal('hide');
                complete(1);
            });
            $('#confirmNo').off('click').on('click', () => {
                $('#confirm-default-all').modal('hide');
                complete(0);
            });
        });
        var data = $('#default_template').serializeArray();
        data.push({name:'default_all', value:change_all});
        showSpinner();
        $.post({
            url: admin_url + 'actions/email_make_default.php',
            data: data,
            dataType: 'json',
            success: function (result) {
                $('#email_template > .row').html(result.template);
                $('.page-content').prepend(result.msg);
                initListenerEmailTemplateList();
                if (change_all) {
                    listEmail();
                }
            }
        }).always(() => hideSpinner());
    });
}

function initListenerEmailEdit() {
    initEmailPreviewHeight('#email_edit');

    $('#email_id_email_template').off('change').on('change', function () {
        refreshRenderEmail();
    });

    $('#email_content').off('keyup').on('keyup', function () {
        refreshRenderEmail();
    });

    const form = $('#email_edit');
    initEmailTranslationEditor(form);
    form.on('submit', function (event) {
        event.preventDefault();
        saveEmail(form);
    });

    $('.back_to_email_list').off('click').on('click', () => {
        listEmail();
    });
}

function refreshRenderEmail(form) {
    const panel = form.find('.email-translation:not([hidden])');
    const template = form.find('#email_id_email_template');
    clearTimeout(form.data('previewTimeout'));
    const request = form.data('previewRequest');
    if (request) {
        request.abort();
    }

    form.data('previewTimeout', setTimeout(() => {
        form.data('previewRequest', $.post({
            url: admin_url + 'actions/' + (template.length ? 'email_render.php' : 'email_template_render.php'),
            dataType: 'json',
            data: {
                id_email_template: template.val(),
                id_language: panel.data('language'),
                email_content: panel.find('.email-translation-html').val(),
                email_content_txt: panel.find('.email-translation-txt').val()
            },
            success: response => {
                if (response.success) {
                    panel.find('.email-preview-html').html(response.email_render);
                    panel.find('.email-preview-txt').text(response.email_render_txt);
                    panel.find('.email-template-warning').prop('hidden', !response.template_is_empty);
                }
            }
        }));
    }, delay));
}

function initListenerEmailList() {
    $('.add_new_email_list').off('click').on('click', () => {
        editEmail();
    });

    $('.search_email').off('click').on('click', () => {
        var search = $('#search').val();
        listEmail(search);
    });
}

let testerRequest;
let testerTimeout;

function displayVariable(id_email, language, flag) {
    const tester = $('#email_tester_form');
    const fields = tester.find('#edit_variable');
    const send = tester.find('.send_email');
    clearTimeout(testerTimeout);
    if (testerRequest) {
        testerRequest.abort();
    }
    send.prop('disabled', true);

    const previewOnly = language !== undefined;
    let data = {id_email: id_email};
    if (previewOnly) {
        data = tester.serializeArray().filter(field => field.name === 'id_email' || field.name.startsWith('variables['));
        data.push({name: 'id_language', value: language}, {name: 'preview_only', value: 1});
    } else {
        fields.empty();
    }
    if (!id_email) {
        return;
    }

    showSpinner();
    testerRequest = $.post({
        url: admin_url + 'actions/variables_display.php',
        dataType: 'json',
        data: data,
        success: function (response) {
            if (previewOnly) {
                const preview = fields.find('#email_tester_preview').html(response.template || '');
                const valid = preview.find('[data-email-preview]').length > 0;
                if (valid && flag) {
                    selectEmailLanguage(fields.find('.email-tester-flag'), flag);
                }
                fields.find('[name="id_language"]').val(valid ? language : '');
            } else {
                fields.html(response.template || '');
            }
            send.prop('disabled', !fields.find('[name="id_language"]').val());
            $('.page-content').prepend(response.msg);
        }
    }).always(() => hideSpinner());
}

function initListenerEmailTester() {
    const tester = $('#email_tester_form');
    const email = tester.find('#select_email');
    email.on('change', function () {
        displayVariable(email.val());
    });

    tester.on('click', '.email-tester-flag', function (event) {
        event.preventDefault();
        const flag = $(this);
        displayVariable(email.val(), flag.data('language'), flag);
    }).on('input', '#edit_variable input[type="text"]', function () {
        const language = tester.find('[name="id_language"]').val();
        clearTimeout(testerTimeout);
        if (language || language === undefined) {
            testerTimeout = setTimeout(() => displayVariable(email.val(), language ?? ''), delay);
        }
    }).on('submit', function (event) {
        event.preventDefault();
        if (tester.find('.send_email').prop('disabled')) {
            return;
        }
        showSpinner();
        $.post({
            url: admin_url + 'actions/email_tester_send.php',
            dataType: 'json',
            data: tester.serialize(),
            success: function (response) {
                $('.page-content').prepend(response.msg);
            }
        }).always(() => hideSpinner());
    });
}

function updateSelect(select_id, options, type) {
    var id;
    var text;
    const select = $('#' + select_id);
    select.empty();
    $.each(options, function (i, item) {
        if (type == 'email') {
            id = item.id_email;
            text = item.code + ' - ' + item.title;
        } else if (type =='email_template') {
            id = item.id_email_template;
            text = item.code;
        }
        select.append($('<option>', {
            value: id,
            text: text
        }));
    });
    if (type === 'email') {
        select.val(null).trigger('change');
    }
}
