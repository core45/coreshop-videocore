{{-- The one script shared by every picker on the page. It waits for DOMContentLoaded because jQuery loads at the end of the admin layout. --}}
<script type="application/json" id="videocore-picker-config">{!! json_encode([
    'searchUrl' => route('admin.videocore.picker.search', absolute: false),
    'badgeClasses' => collect(\Core45\VideoCore\Enums\VideoState::cases())->mapWithKeys(fn (\Core45\VideoCore\Enums\VideoState $state): array => [$state->value => $state->badgeClass()])->all(),
    'text' => [
        'select' => __('videocore::picker.select'),
        'loading' => __('videocore::picker.loading'),
        'empty' => __('videocore::picker.empty'),
        'error' => __('videocore::picker.error'),
        'pageOf' => __('videocore::picker.page_of', ['page' => ':page', 'last' => ':last']),
        'openVideo' => __('videocore::picker.open_video'),
        'unknownVideo' => __('videocore::picker.unknown_video'),
        'deletedVideo' => __('videocore::picker.deleted_video'),
    ],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!}</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var $ = window.jQuery;
    var configNode = document.getElementById('videocore-picker-config');
    var $modal = $('#videocore-picker-modal');
    if (!$ || !configNode || !$modal.length) { return; }
    var cfg = JSON.parse(configNode.textContent);
    var uuid = /^https:\/\/[^\s?#]+\/embed\/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(?:[?#].*)?$/;
    var active = null, page = 1, lastPage = 1, timer = null;
    $modal.appendTo('body');
    $('[data-videocore-picker] [data-role=choose]').removeClass('d-none');

    function el(tag, text, className) {
        var node = document.createElement(tag);
        if (text !== undefined && text !== null) { node.textContent = text; }
        if (className) { node.className = className; }
        return node;
    }

    function summary($picker, row, warning) {
        var box = $picker.find('[data-role=summary]').empty()[0];
        if (warning) { box.appendChild(el('div', warning, 'alert alert-warning py-1 mb-0')); return; }
        if (!row) { return; }
        var line = el('span');
        line.appendChild(el('strong', row.title));
        line.appendChild(document.createTextNode(' '));
        line.appendChild(el('span', row.state_label, 'badge ' + (cfg.badgeClasses[row.state] || 'badge-secondary')));
        if (row.detail_url) {
            var link = el('a', cfg.text.openVideo);
            link.setAttribute('href', row.detail_url);
            link.setAttribute('target', '_blank');
            link.setAttribute('rel', 'noopener');
            line.appendChild(document.createTextNode(' '));
            line.appendChild(link);
        }
        box.appendChild(line);
    }

    function resolveField($picker) {
        var match = uuid.exec($.trim($($picker.data('field')).val() || ''));
        if (!match) { summary($picker, null, null); return; }
        $.getJSON(cfg.searchUrl, { video: match[1], context: $picker.data('context') }).done(function (res) {
            var row = res.data && res.data[0];
            if (!row) { summary($picker, null, cfg.text.unknownVideo); }
            else if (row.state === 'deleted') { summary($picker, null, cfg.text.deletedVideo); }
            else { summary($picker, row, null); }
        });
    }

    function load() {
        var $status = $modal.find('[data-role=status]').text(cfg.text.loading);
        $.getJSON(cfg.searchUrl, {
            context: active.data('context'), q: $modal.find('[data-role=q]').val(),
            state: $modal.find('[data-role=state]').val(), page: page
        }).done(function (res) {
            var body = $modal.find('[data-role=rows]').empty()[0];
            lastPage = res.last_page;
            $status.text(res.data.length ? '' : cfg.text.empty);
            res.data.forEach(function (row) {
                var tr = el('tr');
                var title = el('td');
                title.appendChild(el('strong', row.title));
                if (row.reason) { title.appendChild(el('div', row.reason, 'small text-danger')); }
                tr.appendChild(title);
                tr.appendChild(el('td', row.state_label));
                tr.appendChild(el('td', row.duration));
                tr.appendChild(el('td', row.protection_label));
                var action = el('td');
                var button = el('button', cfg.text.select, 'btn btn-sm btn-primary');
                button.type = 'button';
                if (!row.selectable) { button.disabled = true; }
                button.addEventListener('click', function () {
                    $(active.data('field')).val(row.embed_url).trigger('change');
                    summary(active, row, null);
                    $modal.modal('hide');
                });
                action.appendChild(button);
                tr.appendChild(action);
                body.appendChild(tr);
            });
            $modal.find('[data-role=pageinfo]').text(cfg.text.pageOf.replace(':page', res.page).replace(':last', res.last_page));
            $modal.find('[data-role=prev]').prop('disabled', res.page <= 1);
            $modal.find('[data-role=next]').prop('disabled', res.page >= res.last_page);
        }).fail(function () { $status.text(cfg.text.error); });
    }

    $(document).on('click', '[data-videocore-picker] [data-role=choose]', function () {
        active = $(this).closest('[data-videocore-picker]');
        page = 1;
        $modal.modal('show');
        load();
    });
    $(document).on('change', '[data-videocore-picker] input, [data-videocore-picker] textarea', function () {
        resolveField($(this).closest('[data-videocore-picker]'));
    });
    $modal.on('click', '[data-tab]', function (event) {
        event.preventDefault();
        var tab = $(this).data('tab');
        $modal.find('[data-tab]').removeClass('active');
        $(this).addClass('active');
        $modal.find('[data-pane]').addClass('d-none').filter('[data-pane=' + tab + ']').removeClass('d-none');
    });
    $modal.on('input', '[data-role=q]', function () { clearTimeout(timer); timer = setTimeout(function () { page = 1; load(); }, 300); });
    $modal.on('change', '[data-role=state]', function () { page = 1; load(); });
    $modal.on('click', '[data-role=prev]', function () { page = Math.max(1, page - 1); load(); });
    $modal.on('click', '[data-role=next]', function () { page = Math.min(lastPage, page + 1); load(); });
    $modal.on('click', '[data-role=use-url]', function () {
        $(active.data('field')).val($.trim($modal.find('[data-role=url]').val())).trigger('change');
        $modal.modal('hide');
    });
});
</script>
