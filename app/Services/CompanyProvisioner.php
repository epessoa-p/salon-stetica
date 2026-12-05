<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Caja;
use App\Models\Cargo;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\MessageTemplate;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\ProductCategory;
use App\Models\Personal;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\StaffSchedule;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Deja una empresa nueva lista para usarse: sucursal principal con su
 * almacén, cargo de administrador, el usuario y la ficha de personal del
 * administrador (en esa sucursal), una caja, los métodos de pago base y los
 * datos habituales de un salón: categorías, cargos, cuentas y plantillas.
 * Corre dentro de la transacción de quien llama.
 */
class CompanyProvisioner
{
    public const SERVICE_CATEGORIES = ['CABELLO', 'COLOR', 'UÑAS', 'FACIAL', 'DEPILACIÓN', 'MAQUILLAJE'];

    public const PRODUCT_CATEGORIES = ['CUIDADO DEL CABELLO', 'COLORACIÓN', 'UÑAS', 'PIEL', 'INSUMOS'];

    /**
     * Quien atiende: su agenda, asistencia y comisiones ya le corresponden por tener
     * ficha de personal, sin permisos. Esto agrega lo que necesita para atender.
     */
    private const ATTENDS_CLIENTS = ['clients.view', 'photos.view', 'photos.create', 'services.view'];

    /** Recepción: citas, clientes, ventas y caja. Sin anular, eliminar, reportes ni finanzas. */
    private const FRONT_DESK = [
        'appointments.view', 'appointments.create', 'appointments.edit', 'reminders.view',
        'clients.view', 'clients.create', 'clients.edit', 'photos.view',
        'services.view', 'products.view', 'stock.view',
        'sales.create', 'quotes.view', 'quotes.create',
        'cash.view', 'cash.open', 'cash.move', 'cash.close', 'exchange_rates.edit',
        'receivables.view', 'receivables.collect',
        'schedules.view', 'attendance.view', 'attendance.mark',
    ];

    /** Cargo => permisos. Cada uno recibe un rol propio de la empresa, que ella puede ajustar. */
    public const CARGOS = [
        'ESTILISTA'   => self::ATTENDS_CLIENTS,
        'MANICURISTA' => self::ATTENDS_CLIENTS,
        'RECEPCIÓN'   => self::FRONT_DESK,
    ];

    /** Nombre => tipo. El saldo empieza en 0: lo da el primer movimiento. */
    public const ACCOUNTS = [
        'CAJA CHICA' => 'caja_chica',
        'BANCO'      => 'banco',
    ];

    public const THANKS_TEMPLATE = ['Gracias por tu visita', 'Hola {nombre}, gracias por visitarnos en {salon}. ¡Esperamos verte pronto!'];

    /**
     * @param  array{branch_name?: ?string, branch_address?: ?string, admin_name: string, admin_email: string, admin_password?: ?string, currency?: ?string, currency_symbol?: ?string, country?: ?string, timezone?: ?string}  $data
     * @return array{company: string, branch: string, caja: string, name: string, username: string, email: string, password: string, generated: bool}
     */
    public function provision(Company $company, array $data): array
    {
        // País, moneda y zona horaria: los elegidos o, si no vienen, los
        // predeterminados (Bolivia: Bs y hora de La Paz).
        $prefs = [];
        $country = strtoupper(trim((string) ($data['country'] ?? '')));
        if (isset(CompanySetting::COUNTRIES[$country])) {
            $prefs['country'] = $country;
        }
        $currency = strtoupper(trim((string) ($data['currency'] ?? ''))) ?: (isset($prefs['country']) ? CompanySetting::COUNTRIES[$country][1] : '');
        if ($currency !== '') {
            $prefs['currency'] = $currency;
            $prefs['currency_symbol'] = trim((string) ($data['currency_symbol'] ?? '')) ?: CompanySetting::currencySymbol($currency);
        }
        $timezone = trim((string) ($data['timezone'] ?? ''));
        if (in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            $prefs['timezone'] = $timezone;
        } elseif (isset($prefs['country'])) {
            $prefs['timezone'] = CompanySetting::COUNTRIES[$country][2];
        }
        if ($prefs) {
            CompanySetting::updateOrCreate(['company_id' => $company->id], $prefs);
            CompanySetting::forget($company->id);
        }

        $branchName = mb_strtoupper(trim($data['branch_name'] ?? '') ?: 'SUCURSAL PRINCIPAL');
        $address = $data['branch_address'] ?? $company->address;

        $warehouse = Warehouse::createForBranch($company->id, $branchName, $address);
        $branch = Branch::create([
            'company_id'   => $company->id,
            'warehouse_id' => $warehouse->id,
            'name'         => $branchName,
            'phone'        => $company->phone,
            'email'        => $company->email,
            'address'      => $address,
            'manager_name' => mb_strtoupper($data['admin_name']),
            'active'       => true,
        ]);

        // Rol «Administrador de Empresa»: todos los permisos de la empresa.
        $role = Role::where('slug', 'admin')->firstOrFail();
        $cargo = Cargo::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->id, 'name' => 'ADMINISTRADOR'],
            ['role_id' => $role->id, 'description' => 'Administra la empresa', 'active' => true],
        );

        $generated = empty($data['admin_password']);
        $password = $generated ? $this->password() : $data['admin_password'];

        $user = User::create([
            'name'           => User::uniqueUsername($data['admin_name']),
            'email'          => mb_strtolower(trim($data['admin_email'])),
            'password'       => Hash::make($password),
            'phone'          => $company->phone,
            'active'         => true,
            'is_super_admin' => false,
        ]);
        $user->companies()->syncWithoutDetaching([$company->id => ['role_id' => $role->id, 'active' => true]]);

        $personal = Personal::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'cargo_id'   => $cargo->id,
            'branch_id'  => $branch->id,
            'user_id'    => $user->id,
            'full_name'  => mb_strtoupper(trim($data['admin_name'])),
            'email'      => $user->email,
            'phone'      => $company->phone,
            'hire_date'  => today(),
            'active'     => true,
        ]);

        // Horario base de lunes a sábado, para que la agenda y la asistencia funcionen desde el día uno.
        foreach (range(1, 6) as $weekday) {
            StaffSchedule::withoutGlobalScopes()->create([
                'company_id'  => $company->id,
                'personal_id' => $personal->id,
                'weekday'     => $weekday,
                'starts_time' => '09:00:00',
                'ends_time'   => '19:00:00',
            ]);
        }

        $caja = Caja::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'branch_id'  => $branch->id,
            'name'       => 'CAJA PRINCIPAL',
            'code'       => 'CJ-01',
            'active'     => true,
            'created_by' => auth()->id() ?? $user->id,
        ]);

        PaymentMethod::seedDefaultsFor($company->id);
        ExpenseCategory::ensureDefaults($company->id);
        $this->seedSalonDefaults($company->id, $user->id);

        // Lo cobrado por QR, tarjeta o transferencia llega al banco.
        $bank = FinancialAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('type', 'banco')->value('id');
        if ($bank) {
            PaymentMethod::withoutGlobalScopes()->where('company_id', $company->id)
                ->whereIn('code', ['qr', 'tarjeta', 'transferencia'])->update(['financial_account_id' => $bank]);
        }

        return [
            'company'   => $company->name,
            'branch'    => $branch->name,
            'caja'      => $caja->name,
            'name'      => $personal->full_name,
            'username'  => $user->name,
            'email'     => $user->email,
            'password'  => $password,
            'generated' => $generated,
        ];
    }

    /** Solo al crear la empresa: a las que ya existen no se les agrega nada. */
    protected function seedSalonDefaults(int $companyId, int $userId): void
    {
        foreach (self::SERVICE_CATEGORIES as $name) {
            ServiceCategory::withoutGlobalScopes()->create(['company_id' => $companyId, 'name' => $name, 'active' => true, 'created_by' => $userId]);
        }

        foreach (self::PRODUCT_CATEGORIES as $name) {
            ProductCategory::withoutGlobalScopes()->create(['company_id' => $companyId, 'name' => $name, 'active' => true, 'created_by' => $userId]);
        }

        foreach (self::CARGOS as $name => $permissions) {
            $role = Role::create(['company_id' => $companyId, 'name' => $name, 'slug' => Role::uniqueSlug($name)]);
            $role->permissions()->sync(Permission::whereIn('slug', $permissions)->pluck('id'));
            Cargo::withoutGlobalScopes()->create(['company_id' => $companyId, 'role_id' => $role->id, 'name' => $name, 'active' => true]);
        }

        foreach (self::ACCOUNTS as $name => $type) {
            FinancialAccount::withoutGlobalScopes()->create(['company_id' => $companyId, 'name' => $name, 'type' => $type, 'active' => true, 'created_by' => $userId]);
        }

        // Las cuatro base las crea el servicio; «gracias» se agrega como una más de las generales.
        $messages = app(MessageService::class);
        foreach (array_keys(MessageTemplate::TYPES) as $type) {
            $messages->templatesFor($companyId, $type);
        }
        MessageTemplate::withoutGlobalScopes()->create([
            'company_id' => $companyId, 'type' => 'general', 'name' => self::THANKS_TEMPLATE[0], 'body' => self::THANKS_TEMPLATE[1],
            'is_default' => false, 'active' => true, 'created_by' => $userId,
        ]);
    }

    /** Contraseña legible de 10 caracteres (sin 0/O ni 1/l para dictarla sin errores). */
    /** Contraseña legible: sin caracteres que se confundan (0/O, 1/l/I). */
    public function password(): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 10; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $out;
    }
}
