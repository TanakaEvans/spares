<?php

namespace Tests\Feature;

use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\JobCardCheck;
use App\Models\JobCardNote;
use App\Models\Technician;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\ClockingService;
use App\Services\ForgetCustomer;
use App\Services\JobCardService;
use App\Support\LicenceDisc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** The car when it came, the check before it leaves, and the licence disc. */
class JobCheckTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private const DISC = '%MVL1CC54%0154%4024T0BN%1%40240250N4RT%DKR551L%FDK123L%Sedan (closed top) / Sedan (toe-kap)%VOLKSWAGEN%POLO VIVO%White / Wit%AAVZZZ6RZGU000001%CLS123456%2027-03-31%';

    private function job(string $status = 'open'): JobCard
    {
        $this->turn('workshop.checklists', true);
        $this->setSetting('workshop.checkin_checklist', "Spare wheel\n\nRadio\nRadio");
        $this->setSetting('workshop.final_checklist', "Wheel nuts tight\nRoad test done");
        Storage::fake('local');

        return JobCard::create(['job_number' => 'CHK-1', 'branch_id' => $this->north->id, 'customer_id' => $this->customer->id, 'status' => $status, 'opened_by' => $this->owner->id,
            'vehicle_id' => CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => 'CHK 1 L'])->id]);
    }

    private function signature(): string
    {
        $im = imagecreatetruecolor(60, 20);
        ob_start();
        imagepng($im);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    public function test_check_in_can_change_until_the_customer_signed(): void
    {
        $job = $this->job();
        $this->actingAs($this->owner)->get(route('workshop.jobs.show', $job))->assertInertia(fn (Assert $p) => $p->where('checks.on', true)->where('checks.in_items', ['Spare wheel', 'Radio'])->where('checks.in', null));
        $in = ['answers' => [['item' => 'Spare wheel', 'answer' => 'yes'], ['item' => 'Radio', 'answer' => 'no']], 'fuel' => 2, 'marks' => [['x' => 30.5, 'y' => 20, 'kind' => 'dent']], 'remarks' => 'Seat is torn'];
        $this->post(route('workshop.checks.in', $job), ['marks' => [['x' => 300, 'y' => 1, 'kind' => 'hole']]] + $in)->assertSessionHasErrors(['marks.0.x', 'marks.0.kind']);
        $this->post(route('workshop.checks.in', $job), $in)->assertSessionHasNoErrors();
        $this->post(route('workshop.checks.in', $job), ['signature' => 'data:image/png;base64,'.base64_encode('<?php')] + $in)->assertSessionHasErrors('signature');
        $this->post(route('workshop.checks.in', $job), ['fuel' => 3, 'signature' => $this->signature(), 'signed_by' => 'Thandi'] + $in)->assertSessionHasNoErrors();
        $check = JobCardCheck::firstOrFail();
        $this->assertSame([3, 'Thandi', 'dent', 1], [$check->fuel, $check->signed_by, $check->marks[0]['kind'], JobCardCheck::count()]);
        Storage::disk('local')->assertExists($check->signature_path);

        $this->post(route('workshop.checks.in', $job), ['fuel' => 0, 'signature' => $this->signature()] + $in)->assertSessionHasErrors('check');
        $this->assertSame(3, $check->fresh()->fuel);
        $this->assertCount(1, Storage::disk('local')->allFiles('jobs')); // the refused signature left nothing behind

        // Other words in the settings do not change what was signed.
        $this->setSetting('workshop.checkin_checklist', 'Something else');
        $this->assertSame('Spare wheel', $check->fresh()->in_answers[0]['item']);
        foreach (['card', 'checkin'] as $what) {
            $this->get(route('workshop.jobs.print', [$job, $what]))->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $this->get(route('workshop.jobs.print', [$job, 'release']))->assertNotFound();
    }

    public function test_no_job_is_finished_before_the_final_check(): void
    {
        $job = $this->job('in_progress');
        $sipho = Technician::create(['name' => 'Sipho', 'branch_id' => $this->north->id, 'is_active' => true]);
        $this->actingAs($this->owner)->post(route('workshop.jobs.transition', $job), ['status' => 'completed'])->assertSessionHasErrors('status');
        app(ClockingService::class)->start($job, $sipho, null);
        app(ClockingService::class)->finish($job, $sipho, null);
        $this->assertSame(['quality_check', null], [$job->fresh()->status, app(ClockingService::class)->running($sipho)]);

        $this->post(route('workshop.checks.final', $job), ['answers' => [['item' => 'Wheel nuts tight', 'answer' => 'ok']]])->assertSessionHasErrors(['check' => 'Not checked yet: Road test done.']);
        $this->assertSame('quality_check', $job->fresh()->status);
        $all = ['answers' => [['item' => 'Wheel nuts tight', 'answer' => 'ok'], ['item' => 'Road test done', 'answer' => 'not_here']]];

        // A part nobody handed over stops it, and then nothing counts as checked.
        $line = $job->parts()->create(['part_id' => $this->filter->id, 'description' => 'Filter', 'qty' => 1, 'unit_price' => 100, 'status' => 'requested']);
        $this->post(route('workshop.checks.final', $job), $all)->assertSessionHasErrors();
        $this->assertNull(JobCardCheck::first()?->out_at);
        $line->update(['status' => 'not_needed']);
        $this->post(route('workshop.checks.final', $job), $all)->assertSessionHasNoErrors();
        $this->assertSame(['completed', $this->owner->id], [$job->fresh()->status, JobCardCheck::first()->out_by]);

        $this->post(route('workshop.checks.collected', $job), ['collected_by' => 'Her brother'])->assertSessionHasErrors('check'); // no invoice yet
        $job->fresh()->update(['status' => 'invoiced']);
        $this->post(route('workshop.checks.collected', $job), ['collected_by' => 'Her brother', 'returned' => 'Old pads'])->assertSessionHasNoErrors();
        $this->post(route('workshop.checks.collected', $job), ['collected_by' => 'Somebody'])->assertSessionHasErrors('check');
        $this->assertSame('Her brother', JobCardCheck::first()->collected_by);
        $this->get(route('workshop.jobs.print', [$job, 'release']))->assertOk();
    }

    public function test_switched_off_nothing_changes_but_old_papers_open(): void
    {
        $job = $this->job('in_progress');
        JobCardCheck::create(['job_card_id' => $job->id, 'in_at' => now(), 'in_answers' => [['item' => 'Radio', 'answer' => 'yes']]]);
        $this->turn('workshop.checklists', false);
        $this->actingAs($this->owner)->post(route('workshop.checks.in', $job), ['answers' => []])->assertForbidden();
        app(JobCardService::class)->transition($job, 'completed');
        $this->assertSame('completed', $job->fresh()->status);
        $this->get(route('workshop.jobs.print', [$job, 'checkin']))->assertOk();
        $this->get(route('workshop.jobs.show', $job))->assertInertia(fn (Assert $p) => $p->where('checks.on', false)->where('checks.in.answers.0.item', 'Radio'));

        // An empty list asks nothing.
        $this->turn('workshop.checklists', true);
        $this->setSetting('workshop.final_checklist', '');
        $job->update(['status' => 'in_progress']);
        app(JobCardService::class)->transition($job->fresh(), 'completed');
        $this->assertSame('completed', $job->fresh()->status);
    }

    public function test_a_scanned_disc_finds_the_car_or_fills_the_form(): void
    {
        $this->assertNull(LicenceDisc::read('hello'));
        $this->assertNull(LicenceDisc::read(str_repeat('%', 14)));
        $this->assertNull(LicenceDisc::read(str_replace('2027-03-31', '2027-02-31', self::DISC))['licence_expiry']);
        $this->assertSame('DKR551L', LicenceDisc::read('%EXTRA'.self::DISC)['registration']); // one field more at the front

        $make = VehicleMake::firstOrCreate(['name' => 'Volkswagen']);
        VehicleModel::firstOrCreate(['make_id' => $make->id, 'name' => 'Polo']);
        $vivo = VehicleModel::firstOrCreate(['make_id' => $make->id, 'name' => 'Polo Vivo']);
        $this->actingAs($this->owner)->postJson(route('workshop.vehicles.disc'), ['code' => 'rubbish'])->assertStatus(422);
        $new = $this->postJson(route('workshop.vehicles.disc'), ['code' => self::DISC])->assertOk()->json('car');
        $this->assertSame(['DKR551L', 'AAVZZZ6RZGU000001', 'White', $make->id, $vivo->id, '2027-03-31'], [$new['registration'], $new['vin'], $new['colour'], $new['make_id'], $new['model_id'], $new['licence_expiry']]);

        $car = CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => 'DKR 551 L', 'licence_expiry' => '2026-03-31', 'is_active' => true]);
        $this->postJson(route('workshop.vehicles.disc'), ['code' => self::DISC])->assertOk()->assertJsonPath('vehicle.id', $car->id);
        $this->assertSame(['2027-03-31', 'AAVZZZ6RZGU000001'], [$car->fresh()->licence_expiry->toDateString(), $car->fresh()->vin]);
    }

    public function test_forgetting_a_customer_removes_signature_and_photos(): void
    {
        $job = $this->job('closed');
        Storage::disk('local')->put('jobs/a.png', 'x');
        Storage::disk('local')->put('jobs/b.jpg', 'x');
        JobCardCheck::create(['job_card_id' => $job->id, 'signature_path' => 'jobs/a.png', 'signed_by' => 'Thandi', 'collected_by' => 'Thandi', 'in_at' => now()]);
        JobCardNote::create(['job_card_id' => $job->id, 'stage' => 'checkin', 'photo_path' => 'jobs/b.jpg']);
        app(ForgetCustomer::class)->forget($this->customer->fresh(), $this->owner->id);
        $this->assertSame([], Storage::disk('local')->allFiles('jobs'));
        $this->assertSame([null, null, 0], [JobCardCheck::first()->signed_by, JobCardCheck::first()->signature_path, JobCardNote::count()]);
    }
}
