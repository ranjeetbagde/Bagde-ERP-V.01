<?php
/**
 * Customer Controller
 */

declare(strict_types=1);

class CustomerController extends Controller
{
    private CustomerModel $model;

    public function __construct()
    {
        $this->model = new CustomerModel();
    }

    /** List all customers */
    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $search = $this->query('search');
        $result = $this->model->getList($page, $search);

        $this->view('customers/index', [
            'pageTitle' => 'Customers',
            'customers' => $result['items'],
            'pagination' => $result,
            'search'    => $search,
        ]);
    }

    /** Show create form */
    public function create(): void
    {
        $this->view('customers/form', ['pageTitle' => 'Add Customer', 'customer' => null]);
    }

    /** Store new customer */
    public function store(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'customers/create');
        }

        $data = [
            'name'            => trim($_POST['name'] ?? ''),
            'mobile'          => trim($_POST['mobile'] ?? ''),
            'email'           => trim($_POST['email'] ?? ''),
            'address'         => trim($_POST['address'] ?? ''),
            'city'            => trim($_POST['city'] ?? ''),
            'state'           => trim($_POST['state'] ?? ''),
            'pincode'         => trim($_POST['pincode'] ?? ''),
            'gst_number'      => trim($_POST['gst_number'] ?? ''),
            'opening_balance' => (float) ($_POST['opening_balance'] ?? 0),
            'balance_type'    => $_POST['balance_type'] ?? 'dr',
            'credit_limit'    => (float) ($_POST['credit_limit'] ?? 0),
            'notes'           => trim($_POST['notes'] ?? ''),
        ];

        $validator = new Validator($data);
        $validator->required('name')->mobile('mobile');

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('customers/create');
        }

        $id = $this->model->createCustomer($data);
        ActivityLog::log(Auth::id(), 'create', 'Created customer: ' . $data['name'], 'customers', $id);
        $this->flashRedirect('success', 'Customer created successfully.', 'customers/' . $id);
    }

    /** Show customer details */
    public function show(string $id): void
    {
        $customer = $this->model->find((int) $id);
        if (!$customer) {
            $this->flashRedirect('error', 'Customer not found.', 'customers');
        }

        $orders = Database::fetchAll(
            'SELECT o.*, m.name as material_name FROM orders o JOIN materials m ON m.id = o.material_id
             WHERE o.customer_id = ? AND o.deleted_at IS NULL ORDER BY o.created_at DESC LIMIT 10',
            [(int) $id]
        );
        $payments = $this->model->getPayments((int) $id);
        $ops = OperationsService::customerProfile((int) $id);

        $this->view('customers/show', [
            'pageTitle' => $customer['name'],
            'customer'  => $customer,
            'orders'    => $orders,
            'payments'  => $payments,
            'ops'       => $ops,
        ]);
    }

    /** Show edit form */
    public function edit(string $id): void
    {
        $customer = $this->model->find((int) $id);
        if (!$customer) {
            $this->flashRedirect('error', 'Customer not found.', 'customers');
        }
        $this->view('customers/form', ['pageTitle' => 'Edit Customer', 'customer' => $customer]);
    }

    /** Update customer */
    public function update(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'customers/' . $id . '/edit');
        }

        $data = [
            'name'         => trim($_POST['name'] ?? ''),
            'mobile'       => trim($_POST['mobile'] ?? ''),
            'email'        => trim($_POST['email'] ?? ''),
            'address'      => trim($_POST['address'] ?? ''),
            'city'         => trim($_POST['city'] ?? ''),
            'state'        => trim($_POST['state'] ?? ''),
            'pincode'      => trim($_POST['pincode'] ?? ''),
            'gst_number'   => trim($_POST['gst_number'] ?? ''),
            'credit_limit' => (float) ($_POST['credit_limit'] ?? 0),
            'notes'        => trim($_POST['notes'] ?? ''),
            'is_active'    => isset($_POST['is_active']) ? 1 : 0,
        ];

        $validator = new Validator($data);
        $validator->required('name')->mobile('mobile');

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('customers/' . $id . '/edit');
        }

        $this->model->update((int) $id, $data);
        ActivityLog::log(Auth::id(), 'update', 'Updated customer: ' . $data['name'], 'customers', (int) $id);
        $this->flashRedirect('success', 'Customer updated successfully.', 'customers/' . $id);
    }

    /** Soft delete customer */
    public function delete(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'customers');
        }

        $customerId = (int) $id;
        $customer = $this->model->find($customerId);
        if (!$customer) {
            $this->flashRedirect('error', 'Customer not found.', 'customers');
        }

        if ((float) ($customer['current_balance'] ?? 0) != 0.0) {
            $this->flashRedirect('error', 'Cannot delete customer with outstanding balance.', 'customers/' . $customerId);
        }

        $orderCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM orders WHERE customer_id = ? AND deleted_at IS NULL',
            [$customerId]
        );
        if ($orderCount > 0) {
            $this->flashRedirect('error', 'Cannot delete customer with existing orders.', 'customers/' . $customerId);
        }

        $tripCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips WHERE customer_id = ? AND deleted_at IS NULL',
            [$customerId]
        );
        if ($tripCount > 0) {
            $this->flashRedirect('error', 'Cannot delete customer with trip history.', 'customers/' . $customerId);
        }

        $ledgerCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM customer_ledger WHERE customer_id = ?',
            [$customerId]
        );
        if ($ledgerCount > 0) {
            $this->flashRedirect('error', 'Cannot delete customer with ledger entries.', 'customers/' . $customerId);
        }

        $this->model->delete($customerId);
        ActivityLog::log(Auth::id(), 'delete', 'Deleted customer ID: ' . $id, 'customers', $customerId);
        $this->flashRedirect('success', 'Customer deleted.', 'customers');
    }

    /** Customer ledger view */
    public function ledger(string $id): void
    {
        $customer = $this->model->find((int) $id);
        if (!$customer) {
            $this->flashRedirect('error', 'Customer not found.', 'customers');
        }

        $from = $this->query('from');
        $to = $this->query('to');
        $ledger = $this->model->getLedger((int) $id, $from, $to);

        $this->view('customers/ledger', [
            'pageTitle' => 'Ledger - ' . $customer['name'],
            'customer'  => $customer,
            'ledger'    => $ledger,
            'from'      => $from,
            'to'        => $to,
        ]);
    }

    /** Customer statement (printable) */
    public function statement(string $id): void
    {
        $customer = $this->model->find((int) $id);
        if (!$customer) {
            $this->flashRedirect('error', 'Customer not found.', 'customers');
        }

        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');
        $ledger = $this->model->getLedger((int) $id, $from, $to);

        $this->view('customers/statement', [
            'pageTitle' => 'Statement',
            'customer'  => $customer,
            'ledger'    => $ledger,
            'from'      => $from,
            'to'        => $to,
        ], 'print');
    }

    /** AJAX customer search */
    public function search(): void
    {
        $term = $this->query('q', '');
        $results = $this->model->searchCustomers($term);
        $this->json($results);
    }
}
