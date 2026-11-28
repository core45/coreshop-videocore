{{--
    Chart.js (pinned, subresource integrity) and the initialiser for every [data-videocore-chart] block.
    Include inside @section('scripts') after @parent. @once keeps it to a single copy per page.
--}}
@once
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js" integrity="sha384-bs/nf9FbdNouRbMiFcrcZfLXYPKiPaGVGplVbv7dLGECccEXDW+S3zjqSKR5ZEaD" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
    (function () {
        var colors = ['#20a8d8', '#4dbd74', '#f86c6b', '#ffc107', '#6f42c1'];

        function draw() {
            if (typeof Chart === 'undefined') { return; }
            document.querySelectorAll('script[data-videocore-chart]').forEach(function (node) {
                var canvas = document.getElementById(node.getAttribute('data-videocore-chart'));
                if (!canvas || canvas.getAttribute('data-drawn')) { return; }
                var spec;
                try { spec = JSON.parse(node.textContent); } catch (e) { return; }
                canvas.setAttribute('data-drawn', '1');
                new Chart(canvas, {
                    type: spec.type,
                    data: {
                        labels: spec.labels,
                        datasets: spec.datasets.map(function (set, index) {
                            return {
                                label: set.label, data: set.data,
                                borderColor: colors[index % colors.length], backgroundColor: colors[index % colors.length],
                                tension: 0.2, pointRadius: spec.labels.length > 60 ? 0 : 2, spanGaps: false
                            };
                        })
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        scales: { y: { beginAtZero: true, max: spec.percent ? 100 : undefined } }
                    }
                });
            });
        }

        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', draw); } else { draw(); }
        window.addEventListener('load', draw);
    })();
</script>
@endonce
