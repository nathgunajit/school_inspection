<?php

namespace Database\Seeders;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\MasterValue;
use App\Models\Permission;
use App\Models\RegistrationRequest;
use App\Models\State;
use App\Models\User;
use App\Models\UserJurisdiction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo officers: 4 per level (State, District, Block, Cluster) plus one rejected account (the pending one was removed 09-12-2026) (Modification V13),
 * and since 27-11-2026 a District Programmer (District) and a Block MIS (Block).
 * All demo accounts use the password Demo@1234. Never run in production.
 */
class DemoUserSeeder extends Seeder
{
    public const PASSWORD = 'Demo@1234';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('DemoUserSeeder skipped in production.');

            return;
        }

        $state = State::where('code', '18')->firstOrFail();
        $desig = fn ($code) => MasterValue::idFor('designation', $code);

        // Modification V13: demo officers sit on the current Location Master (the first two districts
        // by code, the first two blocks of each and the first cluster of each block), never fixed IDs.
        $districts = District::where('is_active', true)->whereHas('blocks.clusters')->orderBy('code')->take(2)->get();
        if ($districts->count() < 2) {
            $this->command?->warn('DemoUserSeeder needs at least two districts with blocks and clusters.');

            return;
        }
        // 15-12-2026 (round 37): a cluster with Active schools when there is one (a CRCC on a cluster of Closed schools gets no Today's list)
        $blocks = $districts->flatMap(fn ($d) => Block::where('district_id', $d->id)->where('is_active', true)->whereHas('clusters')
            ->orderByRaw('case when exists (select 1 from clusters c join schools s on s.cluster_id = c.id where c.block_id = blocks.id and s.status = ?) then 0 else 1 end', ['active'])
            ->orderBy('code')->take(2)->get())->values();
        $clusters = $blocks->map(fn ($b) => Cluster::where('block_id', $b->id)->where('is_active', true)
            ->orderByRaw('case when exists (select 1 from schools s where s.cluster_id = clusters.id and s.status = ?) then 0 else 1 end', ['active'])
            ->orderBy('code')->first())->values();
        [$d1, $d2] = [$districts[0], $districts[1]];
        $b = fn (int $i) => $blocks[$i % $blocks->count()];
        $c = fn (int $i) => $clusters[$i % $clusters->count()];
        // V16 (27-11-2026): approving and managing users follow the designation (9000000015 District Programmer, 9000000025 Block MIS), no grants

        $users = [
            // mobile, name, gender, level, designation, location, status, extra permissions
            ['9000000001', 'Ananya Sharma',    'female', UserLevel::State,    'joint_director',               null,  UserStatus::Active, []],
            ['9000000002', 'Bikash Kalita',    'male',   UserLevel::State,    'joint_director',               null,  UserStatus::Active, []],
            ['9000000003', 'Chandana Bora',    'female', UserLevel::State,    'joint_director',               null,  UserStatus::Active, []],
            ['9000000004', 'Dipankar Saikia',  'male',   UserLevel::State,    'joint_director',               null,  UserStatus::Active, []],
            ['9000000011', 'Rakesh Baruah',    'male',   UserLevel::District, 'district_education_officer',   $d1,   UserStatus::Active, []],
            ['9000000012', 'Meera Kalita',     'female', UserLevel::District, 'inspector_of_schools',         $d1,   UserStatus::Active, []],
            ['9000000013', 'Nabajit Deka',     'male',   UserLevel::District, 'district_education_officer',   $d2,   UserStatus::Active, []],
            ['9000000014', 'Rupali Das',       'female', UserLevel::District, 'district_project_coordinator', $d2,   UserStatus::Active, []],
            ['9000000021', 'Sanjay Das',       'male',   UserLevel::Block,    'block_education_officer',      $b(0), UserStatus::Active, []],
            ['9000000022', 'Priya Gogoi',      'female', UserLevel::Block,    'block_education_officer',      $b(1), UserStatus::Active, []],
            ['9000000023', 'Imran Hussain',    'male',   UserLevel::Block,    'block_mission_coordinator',    $b(2), UserStatus::Active, []],
            ['9000000024', 'Deepa Bora',       'female', UserLevel::Block,    'block_resource_person',        $b(3), UserStatus::Active, []],
            ['9000000031', 'Arjun Saikia',     'male',   UserLevel::Cluster,  'cluster_resource_coordinator', $c(0), UserStatus::Active, []],
            ['9000000032', 'Kavita Deka',      'female', UserLevel::Cluster,  'cluster_resource_coordinator', $c(1), UserStatus::Active, []],
            ['9000000033', 'Rohit Nath',       'male',   UserLevel::Cluster,  'cluster_resource_coordinator', $c(2), UserStatus::Active, []],
            ['9000000034', 'Sunita Rabha',     'female', UserLevel::Cluster,  'cluster_resource_coordinator', $c(3), UserStatus::Active, []],
            // Approval queue
            null, // 09-12-2026 (user request): 9000000041 Amit Phukan (pending) removed; the slot keeps the later DEMO00nn employee IDs
            ['9000000044', 'Gita Barman',      'female', UserLevel::Cluster,  'cluster_resource_coordinator', $c(1), UserStatus::Rejected, []],
            // 27-11-2026: District Programmer (District level) and Block MIS (Block level); last, so the DEMO00nn employee IDs of the others stay
            ['9000000015', 'Pranjal Bhuyan',   'male',   UserLevel::District, 'district_programmer',          $d1,   UserStatus::Active, []],
            ['9000000025', 'Nisha Talukdar',   'female', UserLevel::Block,    'block_mis',                    $b(0), UserStatus::Active, []],
            // 09-12-2026: VSK (Vidya Samiksha Kendra), made by the State Admin (no designation, no registration request)
            ['9000000051', 'Bhaskar Medhi',    'male',   UserLevel::Vsk,      null,                           $d1,   UserStatus::Active, []],
        ];
        $idProof = $this->idProofFile();
        $n = 0;

        foreach ($users as $row) {
            $n++;
            if ($row === null) {
                continue; // a removed demo account
            }
            [$mobile, $name, $gender, $level, $designation, $loc, $status, $perms] = $row;
            $user = User::updateOrCreate(['mobile' => $mobile], [
                'name' => $name,
                'gender' => $gender,
                'designation_id' => $designation ? $desig($designation) : null,
                'employee_id' => 'DEMO'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                'email' => null,
                'password' => self::PASSWORD,
                'level' => $level,
                'status' => $status,
                'id_proof_path' => $idProof,
                'id_proof_original_name' => 'demo-id-card.png',
                'must_change_password' => false,
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ]);

            // Jurisdiction from the location (cluster -> block -> district -> state)
            $cluster = $loc instanceof Cluster ? $loc : null;
            $block = $cluster?->block ?? ($loc instanceof Block ? $loc : null);
            $district = $block?->loadMissing('district')->district ?? ($loc instanceof District ? $loc : null);
            UserJurisdiction::updateOrCreate(
                ['user_id' => $user->id, 'end_date' => null],
                [
                    'state_id' => $state->id,
                    'district_id' => $level->needsDistrict() ? $district?->id : null,
                    'block_id' => $level->needsBlock() ? $block?->id : null,
                    'cluster_id' => $level->needsCluster() ? $cluster?->id : null,
                    'start_date' => now()->subMonths(6)->toDateString(),
                ]
            );

            $user->directPermissions()->sync(
                Permission::whereIn('slug', $perms)->pluck('id')->mapWithKeys(fn ($id) => [$id => ['granted_at' => now()]])->all()
            );

            if ($level->isVsk()) {
                $user->vskDistricts()->sync([$d1->id, $d2->id]); // 09-12-2026: a VSK user may cover several districts
                continue; // never registered
            }
            $reqStatus = match ($status) {
                UserStatus::Pending => 'pending',
                UserStatus::Rejected => 'rejected',
                default => 'approved',
            };
            RegistrationRequest::updateOrCreate(['user_id' => $user->id], [
                'status' => $reqStatus,
                'reason' => $reqStatus === 'rejected' ? 'Identity proof is not readable. Please upload a clear copy.' : null,
                'decided_at' => $reqStatus === 'pending' ? null : now()->subMonths(5),
            ]);
        }

        $this->command?->info('Demo users seeded: '.count(array_filter($users)).' accounts, password '.self::PASSWORD);
    }

    /** A simple placeholder ID card image on the private disk. */
    private function idProofFile(): string
    {
        $path = 'id-proofs/demo-id-card.png';
        $disk = Storage::disk('private');
        if ($disk->exists($path)) {
            return $path;
        }

        $img = imagecreatetruecolor(640, 400);
        imagefill($img, 0, 0, imagecolorallocate($img, 238, 242, 255));
        imagefilledrectangle($img, 0, 0, 640, 70, imagecolorallocate($img, 67, 56, 202));
        $white = imagecolorallocate($img, 255, 255, 255);
        $ink = imagecolorallocate($img, 30, 41, 59);
        imagestring($img, 5, 24, 26, 'DEPARTMENT OF SCHOOL EDUCATION - DEMO ID CARD', $white);
        imagefilledrectangle($img, 24, 100, 184, 300, imagecolorallocate($img, 199, 210, 254));
        imagestring($img, 5, 210, 120, 'Name: Demo Officer', $ink);
        imagestring($img, 5, 210, 160, 'Employee ID: DEMO', $ink);
        imagestring($img, 5, 210, 200, 'For testing only', $ink);

        ob_start();
        imagepng($img);
        $disk->put($path, ob_get_clean());
        imagedestroy($img);

        return $path;
    }
}
