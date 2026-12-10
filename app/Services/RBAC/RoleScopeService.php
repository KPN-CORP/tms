<?php

namespace App\Services\RBAC;

use App\Models\Company;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung scope data efektif untuk seorang User berdasarkan
 * restriction (restrict) pada SEMUA role yang dimilikinya (union).
 *
 * Aturan:
 *  - Dimensi kosong pada suatu role = "semua" untuk role itu.
 *  - Scope user = GABUNGAN (union) scope tiap role. Maka satu role tanpa
 *    restrict membuat user bisa akses semua pada dimensi tsb.
 *  - Hierarki dijaga per role: Business Unit -> Company -> Location.
 *  - User tanpa role sama sekali = tidak boleh akses apa pun (collection kosong).
 *
 * NILAI KEMBALI — tiga kemungkinan, dan ketiganya BERBEDA artinya:
 *
 *    null                -> TIDAK DIBATASI. Pemanggil tidak boleh memasang
 *                           klausa apa pun untuk dimensi ini.
 *    Collection kosong   -> tidak boleh apa pun (user tanpa role, atau hierarki
 *                           yang berpotongan kosong).
 *    Collection berisi   -> hanya ID ini yang boleh.
 *
 * `null` menggantikan kebiasaan lama "kembalikan SEMUA id". Dulu dimensi tanpa
 * restrict di-expand menjadi `BusinessUnit::pluck('id')` — dan untuk employee
 * bahkan `User::pluck('id')`, yakni SELURUH direktori hcis — lalu seluruh daftar
 * itu ditempelkan ke `whereIn (...)`. Selain memindahkan ribuan literal ke dalam
 * SQL, bentuk itu juga mematikan pemakaian indeks. "Tidak dibatasi" sekarang
 * berarti benar-benar tanpa klausa.
 *
 * Hasilnya di-memoisasi untuk satu request (lihat AppServiceProvider: service ini
 * scoped), karena Idea::scopeVisibleTo() memanggil ketiga dimensi sekaligus dan
 * dimensi Location bergantung pada Company yang bergantung pada Business Unit.
 */
class RoleScopeService
{
    /** Hasil union per (user, dimensi) selama satu request. */
    private array $memoUser = [];

    /** Hasil per (role, dimensi) selama satu request. */
    private array $memoRole = [];

    /** @return Collection<int, int>|null null = tidak dibatasi */
    public function businessUnitIds(User $user): ?Collection
    {
        return $this->union($user, 'bu', fn (Role $role) => $this->roleBusinessUnitIds($role));
    }

    /** @return Collection<int, int>|null null = tidak dibatasi */
    public function companyIds(User $user): ?Collection
    {
        return $this->union($user, 'company', fn (Role $role) => $this->roleCompanyIds($role));
    }

    /** @return Collection<int, int>|null null = tidak dibatasi */
    public function locationIds(User $user): ?Collection
    {
        return $this->union($user, 'location', fn (Role $role) => $this->roleLocationIds($role));
    }

    /** @return Collection<int, int>|null null = tidak dibatasi */
    public function employeeIds(User $user): ?Collection
    {
        return $this->union($user, 'employee', fn (Role $role) => $this->roleEmployeeIds($role));
    }

    /* ---- Union lintas role ------------------------------------------- */

    private function union(User $user, string $dimensi, callable $perRole): ?Collection
    {
        $kunci = $user->getKey() . ':' . $dimensi;

        if (array_key_exists($kunci, $this->memoUser)) {
            return $this->memoUser[$kunci];
        }

        return $this->memoUser[$kunci] = $this->hitungUnion($user, $perRole);
    }

    private function hitungUnion(User $user, callable $perRole): ?Collection
    {
        // Satu query untuk ketiga dimensi, bukan tiga query per role.
        $user->loadMissing(['roles.businessUnits', 'roles.companies', 'roles.locations']);

        if ($user->roles->isEmpty()) {
            return collect();
        }

        $gabungan = collect();

        foreach ($user->roles as $role) {
            $ids = $perRole($role);

            // Satu role tanpa restrict membuka SELURUH dimensi — union-nya
            // tidak mungkin lebih sempit, jadi berhenti di sini.
            if ($ids === null) {
                return null;
            }

            $gabungan = $gabungan->merge($ids);
        }

        return $gabungan->unique()->sort()->values();
    }

    /* ---- Scope per satu role (hierarki + blank=semua) ---------------- */

    private function perRole(Role $role, string $dimensi, callable $hitung): ?Collection
    {
        $kunci = $role->getKey() . ':' . $dimensi;

        if (array_key_exists($kunci, $this->memoRole)) {
            return $this->memoRole[$kunci];
        }

        return $this->memoRole[$kunci] = $hitung($role);
    }

    private function roleBusinessUnitIds(Role $role): ?Collection
    {
        return $this->perRole($role, 'bu', function (Role $role) {
            $restricted = $role->businessUnits->pluck('id');

            return $restricted->isNotEmpty() ? $restricted->values() : null;
        });
    }

    private function roleCompanyIds(Role $role): ?Collection
    {
        return $this->perRole($role, 'company', function (Role $role) {
            $bu = $this->roleBusinessUnitIds($role);
            $restricted = $role->companies->pluck('id');

            // BU tidak dibatasi -> basisnya SELURUH company (companies.business_unit_id
            // tidak nullable, jadi setiap company pasti punya BU). Memotong daftar
            // restrict dengan "semua" tidak mengubah apa pun, jadi cukup pakai apa
            // adanya — dan tanpa restrict pun hasilnya tetap "tidak dibatasi".
            if ($bu === null) {
                return $restricted->isNotEmpty() ? $restricted->values() : null;
            }

            $base = Company::whereIn('business_unit_id', $bu)->pluck('id');

            return $restricted->isNotEmpty()
                ? $restricted->intersect($base)->values()
                : $base->values();
        });
    }

    private function roleLocationIds(Role $role): ?Collection
    {
        return $this->perRole($role, 'location', function (Role $role) {
            $company = $this->roleCompanyIds($role);
            $restricted = $role->locations->pluck('id');

            // Sama seperti company: locations.company_id tidak nullable.
            if ($company === null) {
                return $restricted->isNotEmpty() ? $restricted->values() : null;
            }

            $base = Location::whereIn('company_id', $company)->pluck('id');

            return $restricted->isNotEmpty()
                ? $restricted->intersect($base)->values()
                : $base->values();
        });
    }

    private function roleEmployeeIds(Role $role): ?Collection
    {
        return $this->perRole($role, 'employee', function (Role $role) {
            // role_employees ada di koneksi mysql; relasi employees() (User) jatuh ke
            // kpncorp. Baca langsung via mysql agar tak error di staging.
            $restricted = DB::connection('mysql')->table('role_employees')
                ->where('role_id', $role->getKey())
                ->pluck('user_id');

            return $restricted->isNotEmpty() ? $restricted->values() : null;
        });
    }
}
