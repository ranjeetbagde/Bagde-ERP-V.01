<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-cart-plus"></i> Stock Purchase</h5>
                <a href="<?= base_url('stock') ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= base_url('stock/purchase/store') ?>" id="purchaseForm">
                    <?= CSRF::field() ?>
                    <div class="mb-3">
                        <label class="form-label">Material <span class="text-danger">*</span></label>
                        <select name="material_id" class="form-select" required>
                            <option value="">Select Material</option>
                            <?php foreach ($materials ?? [] as $m): ?>
                            <option value="<?= $m['id'] ?>"><?= e($m['name']) ?> (<?= e($m['unit']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Purchase Date</label>
                        <input type="date" name="purchase_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Quantity</label>
                            <input type="number" step="0.001" name="quantity" id="quantity" class="form-control" oninput="calcPurchase()" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Rate</label>
                            <input type="number" step="0.01" name="rate" id="rate" class="form-control" oninput="calcPurchase()" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Amount</label>
                            <input type="number" step="0.01" name="amount" id="amount" class="form-control bg-light" readonly>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Supplier Name</label>
                        <input type="text" name="supplier_name" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" class="form-control" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save"></i> Record Purchase</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php $pageScripts = '<script>function calcPurchase(){const q=parseFloat(document.getElementById("quantity").value)||0,r=parseFloat(document.getElementById("rate").value)||0;document.getElementById("amount").value=fmtAmt(q*r);}</script>'; ?>
