<div class="row justify-content-center">

    <div class="col-lg-10">

        <div class="card">

            <div class="card-header d-flex justify-content-between align-items-center">

                <h5><i class="fas fa-file-alt"></i> Generate Delivery Challan</h5>

                <a href="<?= base_url('challans') ?>" class="btn btn-sm btn-outline-secondary">Back</a>

            </div>

            <div class="card-body">

                <div class="alert alert-info py-2 mb-4">

                    <small><i class="fas fa-info-circle"></i> Select a trip to preview and generate. All challan details are taken automatically from the trip and order.</small>

                </div>

                <?php if (empty($trips)): ?>

                <?= ui('empty_state', [

                    'title' => 'No trips pending challan',

                    'message' => 'Complete a trip dispatch first, then generate the delivery challan from the trip page.',

                    'icon' => 'fa-truck',

                    'action' => '<a href="' . base_url('trips') . '" class="btn btn-primary btn-sm">View Trips</a>',

                ]) ?>

                <?php else: ?>

                <div class="data-table-wrap">

                    <table class="data-table">

                        <thead>

                            <tr>

                                <th>Trip</th>

                                <th>Date</th>

                                <th>Customer</th>

                                <th>Material</th>

                                <th>Qty</th>

                                <th>Destination</th>

                                <th></th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($trips as $t): ?>

                            <tr>

                                <td><a href="<?= base_url('trips/' . $t['id']) ?>"><?= e($t['trip_no']) ?></a></td>

                                <td><?= format_date($t['trip_date']) ?></td>

                                <td><?= e($t['customer_name']) ?></td>

                                <td><?= e($t['material_name']) ?></td>

                                <td><?= e($t['quantity']) ?> <?= e($t['unit']) ?></td>

                                <td><?= e($t['destination'] ?: '—') ?></td>

                                <td class="text-end">

                                    <a href="<?= base_url('challans/preview/' . $t['id']) ?>" class="btn btn-sm btn-primary">Preview & Generate</a>

                                </td>

                            </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>


