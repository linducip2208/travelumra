<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Broadcast;
use App\Models\Branch;
use App\Models\Cluster;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentProvider;
use App\Models\Pilgrim;
use App\Models\PromoCode;
use App\Models\User;
use Filament\Models\Contracts\FilamentUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function makePackage(array $overrides = []): Package
    {
        return Package::create(array_merge([
            'code' => 'TST-' . uniqid(),
            'name' => 'Paket Test',
            'slug' => 'paket-test-' . uniqid(),
            'type' => 'umrah',
            'category' => 'reguler',
            'departure_date' => now()->addMonth(),
            'return_date' => now()->addMonth()->addDays(9),
            'duration_days' => 9,
            'price_quad' => 10000000,
            'price_triple' => 11000000,
            'price_double' => 12000000,
            'price_single' => 15000000,
            'quota' => 10,
            'booked_count' => 0,
            'available_count' => 10,
            'is_active' => true,
        ], $overrides));
    }

    protected function makeBooking(Package $package, array $overrides = []): Booking
    {
        $pilgrim = Pilgrim::factory()->create();

        return Booking::create(array_merge([
            'booking_number' => Booking::generateBookingNumberSafe(),
            'package_id' => $package->id,
            'pilgrim_id' => $pilgrim->id,
            'room_type' => 'quad',
            'package_price' => 10000000,
            'total_price' => 10000000,
            'paid_amount' => 0,
            'remaining_amount' => 10000000,
            'status' => 'pending',
        ], $overrides));
    }

    protected function makeInvoice(Booking $booking, array $overrides = []): Invoice
    {
        return Invoice::create(array_merge([
            'invoice_number' => Invoice::generateInvoiceNumberSafe(),
            'booking_id' => $booking->id,
            'pilgrim_id' => $booking->pilgrim_id,
            'total_amount' => 10000000,
            'paid_amount' => 0,
            'remaining_amount' => 10000000,
            'status' => 'unpaid',
            'due_date' => now()->addDays(7),
        ], $overrides));
    }

    public function test_user_implements_filament_user_and_inactive_is_blocked(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->assertInstanceOf(FilamentUser::class, $admin);
        $this->assertTrue($admin->canAccessFilament());

        $inactive = User::factory()->create(['role' => 'admin', 'is_active' => false]);
        $this->assertFalse($inactive->canAccessFilament());

        $agent = User::factory()->create(['role' => 'agent', 'is_active' => true]);
        $this->assertFalse($agent->canAccessFilament());
    }

    public function test_confirmed_payment_syncs_invoice_and_booking(): void
    {
        $package = $this->makePackage();
        $booking = $this->makeBooking($package);
        $invoice = $this->makeInvoice($booking, ['total_amount' => 10000000, 'remaining_amount' => 10000000]);

        $payment = Payment::create([
            'payment_number' => Payment::generatePaymentNumberSafe(),
            'invoice_id' => $invoice->id,
            'booking_id' => $booking->id,
            'amount' => 4000000,
            'payment_method' => 'transfer',
            'payment_date' => now(),
            'status' => 'pending',
        ]);

        $payment->update(['status' => 'confirmed']);

        $this->assertEquals(4000000, (float) $invoice->fresh()->paid_amount);
        $this->assertEquals(6000000, (float) $invoice->fresh()->remaining_amount);
        $this->assertEquals('partial', $invoice->fresh()->status);
        $this->assertEquals(4000000, (float) $booking->fresh()->paid_amount);

        $second = Payment::create([
            'payment_number' => Payment::generatePaymentNumberSafe(),
            'invoice_id' => $invoice->id,
            'booking_id' => $booking->id,
            'amount' => 6000000,
            'payment_method' => 'transfer',
            'payment_date' => now(),
            'status' => 'confirmed',
        ]);

        $this->assertEquals('paid', $invoice->fresh()->status);
        $this->assertEquals(0, (float) $invoice->fresh()->remaining_amount);
        $this->assertEquals('dp_paid', $booking->fresh()->status);
    }

    public function test_broadcast_command_sends_and_marks_sent(): void
    {
        $sender = User::factory()->create(['role' => 'admin']);
        Pilgrim::factory()->create(['is_active' => true, 'registration_number' => 'JMA-TST-0001']);
        Pilgrim::factory()->create(['is_active' => true, 'registration_number' => 'JMA-TST-0002']);

        $broadcast = Broadcast::create([
            'sender_id' => $sender->id,
            'title' => 'Info Kloter',
            'message' => 'Besok berkumpul jam 7',
            'channel' => 'internal',
            'status' => 'scheduled',
            'scheduled_at' => now()->subMinute(),
        ]);

        $this->artisan('broadcasts:send')->assertSuccessful();

        $broadcast->refresh();
        $this->assertEquals('sent', $broadcast->status);
        $this->assertEquals(2, $broadcast->recipient_count);
        $this->assertEquals(2, $broadcast->sent_count);
    }

    public function test_escalate_overdue_command_uses_valid_statuses(): void
    {
        $package = $this->makePackage(['available_count' => 5, 'booked_count' => 3]);
        $oldPending = $this->makeBooking($package);
        DB::table('bookings')->where('id', $oldPending->id)->update(['created_at' => now()->subDays(10)]);
        $this->makeInvoice($oldPending, ['due_date' => now()->subDays(2)]);

        $departedPkg = $this->makePackage(['departure_date' => now()->subDay()]);
        $confirmed = $this->makeBooking($departedPkg, ['status' => 'confirmed']);

        $this->artisan('bookings:escalate-overdue')->assertSuccessful();

        $this->assertEquals('cancelled', $oldPending->fresh()->status);
        $this->assertEquals('overdue', Invoice::where('booking_id', $oldPending->id)->first()->status);
        $this->assertEquals('departed', $confirmed->fresh()->status);
        $this->assertEquals(6, $package->fresh()->available_count);
    }

    public function test_programmatic_seo_routes_and_sitemap(): void
    {
        $package = $this->makePackage(['category' => 'reguler']);

        $this->get('/s/umrah-reguler')->assertStatus(200);
        $this->get('/s/umrah-ekonomi')->assertStatus(200);
        $this->get('/s/alternatives-to-' . $package->slug)->assertStatus(200);
        $this->get('/s/travel-umrah-murah')->assertStatus(200);
        $this->get('/sitemap.xml')->assertStatus(200);

        $robots = $this->get('/robots.txt')->assertStatus(200)->getContent();
        $this->assertStringContainsString('Sitemap: ' . config('app.url') . '/sitemap.xml', $robots);
        $this->assertStringNotContainsString('Allow: /\\$', $robots);
    }

    public function test_budget_seo_page_without_packages(): void
    {
        $this->get('/s/travel-umrah-murah')->assertStatus(200);
    }

    public function test_booking_success_requires_signature_or_session(): void
    {
        $package = $this->makePackage();
        $booking = $this->makeBooking($package);

        $this->get('/booking/' . $booking->booking_number . '/success')->assertStatus(403);

        $signed = URL::temporarySignedRoute('booking.success', now()->addMinutes(10), [
            'bookingNumber' => $booking->booking_number,
        ]);
        $this->get($signed)->assertStatus(200);
    }

    public function test_booking_with_promo_code_applies_discount(): void
    {
        $package = $this->makePackage(['slug' => 'promo-paket']);
        PromoCode::create([
            'code' => 'HEMAT10',
            'type' => 'percentage',
            'value' => 10,
            'max_discount' => 1000000,
            'is_active' => true,
        ]);

        $response = $this->post('/booking/promo-paket', [
            'full_name' => 'Jamaah Promo',
            'phone' => '08123456789',
            'nik' => '1234567890123456',
            'room_type' => 'quad',
            'payment_method' => 'transfer',
            'promo_code' => 'hemat10',
        ]);

        $response->assertRedirect();
        $booking = Booking::whereHas('pilgrim', fn ($q) => $q->where('full_name', 'Jamaah Promo'))->first();
        $this->assertNotNull($booking);
        $this->assertEquals(1000000, (float) $booking->discount);
        $this->assertEquals(9000000, (float) $booking->total_price);
        $this->assertEquals(9000000, (float) $booking->invoices()->first()->total_amount);
        $this->assertEquals(1, PromoCode::where('code', 'HEMAT10')->first()->used_count);
    }

    public function test_payment_finish_rejects_order_ref_from_another_invoice(): void
    {
        PaymentProvider::create([
            'name' => 'Sim', 'code' => 'simulator', 'api_format' => 'simulator',
            'is_active' => true, 'is_default' => true, 'sort_order' => 1,
        ]);
        $package = $this->makePackage();
        $booking = $this->makeBooking($package);
        $invoice = $this->makeInvoice($booking);

        $this->get('/payment/' . $invoice->id . '/finish?order_id=INV-LAIN-12345')->assertRedirect();
        $this->assertEquals('unpaid', $invoice->fresh()->status);
    }

    public function test_report_pdf_authorization_and_real_pdf(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\RequirePair::class);
        $package = $this->makePackage();
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $booking = $this->makeBooking($package, ['branch_id' => $branchA->id]);
        $invoice = $this->makeInvoice($booking);

        $bmB = User::factory()->create(['role' => 'branch_manager', 'branch_id' => $branchB->id, 'is_active' => true]);
        $this->actingAs($bmB)->get('/download/invoice/' . $invoice->id)->assertStatus(403);
        $this->actingAs($bmB)->get('/download/laporan-penjualan')->assertStatus(403);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $res = $this->actingAs($admin)->get('/download/invoice/' . $invoice->id);
        $res->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $res->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $res->streamedContent() ?: file_get_contents($res->baseResponse->getFile()->getPathname()));
    }

    public function test_api_document_upload_maps_legacy_type_and_stores_metadata(): void
    {
        Storage::fake('local');
        $pilgrim = Pilgrim::factory()->create(['is_active' => true]);
        $token = $pilgrim->createToken('pilgrim-app')->plainTextToken;

        $res = $this->withHeader('Authorization', 'Bearer ' . $token)->post('/api/me/documents/upload', [
            'type' => 'paspor',
            'file' => UploadedFile::fake()->create('paspor.pdf', 100, 'application/pdf'),
        ]);

        $res->assertStatus(201);
        $this->assertDatabaseHas('pilgrim_documents', [
            'pilgrim_id' => $pilgrim->id,
            'type' => 'passport',
            'original_name' => 'paspor.pdf',
        ]);
    }

    public function test_api_v1_alias_and_notifications_endpoint(): void
    {
        $this->makePackage(['name' => 'Paket API V1']);
        $this->getJson('/api/v1/packages')->assertStatus(200)->assertJsonPath('success', true);

        $pilgrim = Pilgrim::factory()->create(['is_active' => true]);
        $token = $pilgrim->createToken('pilgrim-app')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/me/notifications')
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_portal_profile_update_and_notifications_page(): void
    {
        $pilgrim = Pilgrim::factory()->create(['is_active' => true, 'nik' => '1234567890123456']);

        $this->withSession(['portal_pilgrim_id' => $pilgrim->id])
            ->get('/portal/profil')
            ->assertStatus(200)
            ->assertSee('Profil Saya');

        $this->withSession(['portal_pilgrim_id' => $pilgrim->id])
            ->put('/portal/profil', [
                'phone' => '081299998888',
                'email' => 'baru@example.test',
                'city' => 'Bandung',
                'nik' => '9999999999999999',
            ])
            ->assertRedirect();

        $pilgrim->refresh();
        $this->assertEquals('081299998888', $pilgrim->phone);
        $this->assertEquals('baru@example.test', $pilgrim->email);
        $this->assertEquals('1234567890123456', $pilgrim->nik);

        $this->withSession(['portal_pilgrim_id' => $pilgrim->id])
            ->get('/portal/notifikasi')
            ->assertStatus(200);
    }

    public function test_payment_callback_amount_mismatch_rejected_and_replay_is_idempotent(): void
    {
        $privateKey = 'test-private-key';
        PaymentProvider::create([
            'name' => 'Tripay Test',
            'code' => 'tripay-test',
            'api_format' => 'redirect_tripay',
            'api_key_encrypted' => encrypt('api-key'),
            'server_key_encrypted' => encrypt('api-key'),
            'merchant_id' => 'T123',
            'extra_config' => ['private_key' => encrypt($privateKey)],
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
        ]);

        $package = $this->makePackage();
        $booking = $this->makeBooking($package);
        $invoice = $this->makeInvoice($booking);
        $payment = Payment::create([
            'payment_number' => Payment::generatePaymentNumberSafe(),
            'invoice_id' => $invoice->id,
            'booking_id' => $booking->id,
            'amount' => 10000000,
            'payment_method' => 'gateway',
            'payment_date' => now(),
            'status' => 'pending',
            'notes' => 'Provider: tripay-test | Ref: ' . $invoice->invoice_number . '-1',
        ]);

        $payload = [
            'merchant_ref' => $invoice->invoice_number . '-1',
            'reference' => 'REF-001',
            'status' => 'PAID',
            'amount' => 5000000,
            'currency' => 'IDR',
        ];
        $json = json_encode($payload);

        $send = function (array $payload) use ($invoice, $privateKey) {
            $json = json_encode($payload);
            $sig = hash_hmac('sha256', $json, $privateKey);
            return $this->call('POST', '/payment/' . $invoice->id . '/callback', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_CALLBACK_SIGNATURE' => $sig,
            ], $json);
        };

        // Nominal tidak sesuai -> ditolak, tidak boleh melunasi invoice.
        $send($payload)->assertStatus(400);
        $this->assertEquals('pending', $payment->fresh()->status);
        $this->assertEquals('unpaid', $invoice->fresh()->status);

        // Nominal benar -> confirmed.
        $payload['amount'] = 10000000;
        $send($payload)->assertStatus(200);
        $this->assertEquals('confirmed', $payment->fresh()->status);
        $this->assertEquals('paid', $invoice->fresh()->status);

        // Replay callback -> idempotent (200) dan tidak membuat/mengubah pembayaran ganda.
        $send($payload)->assertStatus(200);
        $this->assertEquals(1, Payment::where('invoice_id', $invoice->id)->count());
        $this->assertEquals('paid', $invoice->fresh()->status);
    }

    public function test_operational_report_pdf_can_be_downloaded_by_allowed_roles(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\RequirePair::class);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $finance = User::factory()->create(['role' => 'finance', 'is_active' => true]);

        $res = $this->actingAs($admin)->get('/download/laporan-operasional');
        $res->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $res->headers->get('content-type'));

        $this->actingAs($finance)->get('/download/laporan-operasional')->assertStatus(403);
    }

    public function test_scheduled_blog_post_is_hidden_until_published_at(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        \App\Models\BlogPost::create([
            'title' => 'Artikel Terjadwal Masa Depan',
            'slug' => 'artikel-terjadwal-masa-depan',
            'content' => '<p>Isi</p>',
            'user_id' => $admin->id,
            'is_published' => true,
            'published_at' => now()->addDay(),
        ]);
        \App\Models\BlogPost::create([
            'title' => 'Artikel Sudah Terbit',
            'slug' => 'artikel-sudah-terbit',
            'content' => '<p>Isi</p>',
            'user_id' => $admin->id,
            'is_published' => true,
            'published_at' => now()->subHour(),
        ]);

        $this->get('/blog')->assertStatus(200)->assertSee('Artikel Sudah Terbit')->assertDontSee('Artikel Terjadwal Masa Depan');
        $this->get('/blog/artikel-terjadwal-masa-depan')->assertStatus(404);
        $this->get('/blog/artikel-sudah-terbit')->assertStatus(200);
    }

    public function test_city_seo_matches_airport_with_separator(): void
    {
        $this->makePackage([
            'name' => 'Paket Jakarta Spesial',
            'departure_airport' => 'CGK - Jakarta',
        ]);

        $this->get('/s/umrah-dari-cgk-jakarta')->assertStatus(200)->assertSee('Paket Jakarta Spesial');
    }

    public function test_loyalty_redemption_applies_discount_to_booking_and_invoice(): void
    {
        $package = $this->makePackage();
        $booking = $this->makeBooking($package);
        $invoice = $this->makeInvoice($booking);
        $pilgrim = Pilgrim::find($booking->pilgrim_id);
        \App\Models\LoyaltyPoint::create([
            'pilgrim_id' => $pilgrim->id,
            'points' => 100,
            'transaction_type' => 'earned',
            'description' => 'Poin awal',
        ]);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin);

        \Livewire\Livewire::test(\App\Filament\Pages\LoyaltyRedemption::class)
            ->set('data.pilgrim_id', $pilgrim->id)
            ->set('data.booking_id', $booking->id)
            ->set('data.points', 50)
            ->set('data.value_rupiah', 50000)
            ->set('data.description', 'Tukar poin')
            ->call('redeem');

        $this->assertEquals(50000, (float) $booking->fresh()->discount);
        $this->assertEquals(9950000, (float) $booking->fresh()->total_price);
        $this->assertEquals(9950000, (float) $invoice->fresh()->total_amount);
        $this->assertEquals(9950000, (float) $invoice->fresh()->remaining_amount);
        $this->assertDatabaseHas('loyalty_points', [
            'pilgrim_id' => $pilgrim->id,
            'booking_id' => $booking->id,
            'transaction_type' => 'redeemed',
            'points' => 50,
        ]);
    }

    public function test_waitlist_flow_for_full_package_web_and_api(): void
    {
        $package = $this->makePackage([
            'slug' => 'paket-penuh',
            'available_count' => 0,
        ]);

        $this->get('/booking/paket-penuh')
            ->assertStatus(200)
            ->assertSee('Daftar Tunggu');

        $this->post('/waitlist/paket-penuh', [
            'name' => 'Calon Jamaah',
            'phone' => '081200001111',
            'email' => 'calon@example.test',
        ])->assertRedirect();

        $this->post('/waitlist/paket-penuh', [
            'name' => 'Calon Jamaah',
            'phone' => '081200001111',
        ])->assertRedirect();

        $this->assertEquals(1, \App\Models\BookingWaitlist::where('package_id', $package->id)->count());

        $this->postJson('/api/v1/packages/paket-penuh/waitlist', [
            'name' => 'Calon API',
            'phone' => '081200002222',
        ])->assertStatus(201)->assertJsonPath('success', true);

        $this->assertEquals(2, \App\Models\BookingWaitlist::where('package_id', $package->id)->count());
    }

    public function test_departure_readiness_checklists_and_rooming_list_pdf(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\RequirePair::class);

        $package = $this->makePackage(['departure_date' => now()->addDays(10)]);
        $muthawif = User::factory()->create(['role' => 'muthawif', 'is_muthawif' => true, 'is_active' => true]);
        $leader = User::factory()->create(['role' => 'branch_manager', 'is_active' => true]);
        $cluster = Cluster::create([
            'code' => 'CL-READY-01', 'name' => 'Kloter Kesiapan', 'package_id' => $package->id,
            'muthawif_id' => $muthawif->id, 'tour_leader_id' => $leader->id,
            'capacity' => 20, 'booked_count' => 1, 'status' => 'scheduled',
        ]);

        $booking = $this->makeBooking($package);
        $cluster->bookings()->attach($booking->id, [
            'seat_number' => '1A', 'room_number' => '101', 'catering_group' => 'A',
        ]);
        \App\Models\ClusterChecklist::create([
            'cluster_id' => $cluster->id,
            'title' => 'Konfirmasi hotel',
            'category' => 'akomodasi',
            'is_done' => false,
        ]);

        $readiness = app(\App\Services\DepartureReadinessService::class);
        $result = $readiness->evaluate($cluster->fresh());
        $this->assertGreaterThanOrEqual(0, $result['score']);
        $this->assertLessThanOrEqual(100, $result['score']);
        $this->assertContains('Checklist Operasional', $result['missing']);

        $cluster->checklists()->update(['is_done' => true, 'completed_at' => now()]);
        $result2 = $readiness->evaluate($cluster->fresh());
        $this->assertNotContains('Checklist Operasional', $result2['missing']);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $pdf = $this->actingAs($admin)->get('/download/rooming-list/' . $cluster->id);
        $pdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('content-type'));

        $edit = $this->actingAs($admin)->get('/admin/clusters/' . $cluster->id . '/edit');
        $edit->assertStatus(200);
    }

    public function test_supplier_crud_relation_security_headers_and_password_reset_route(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\RequirePair::class);

        $supplier = \App\Models\Supplier::create([
            'name' => 'PT Maskapai Test',
            'type' => 'airline',
            'is_active' => true,
        ]);
        $category = \App\Models\ExpenseCategory::create(['name' => 'Tiket', 'slug' => 'tiket']);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $expense = \App\Models\Expense::create([
            'expense_number' => 'EXP-SUP-001',
            'expense_category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'created_by' => $admin->id,
            'amount' => 1000000,
            'expense_date' => now(),
            'description' => 'Tiket pesawat',
            'status' => 'approved',
        ]);

        $this->assertEquals('PT Maskapai Test', $expense->supplier->name);
        $this->assertEquals(1, $supplier->expenses()->count());

        $home = $this->get('/');
        $home->assertStatus(200);
        $this->assertEquals('nosniff', $home->headers->get('X-Content-Type-Options'));
        $this->assertEquals('SAMEORIGIN', $home->headers->get('X-Frame-Options'));

        $this->get('/admin/password-reset/request')->assertStatus(200);
    }

    public function test_audit_log_records_model_changes_and_login(): void
    {
        $package = $this->makePackage(['name' => 'Paket Audit']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'created',
            'entity_type' => 'package',
            'entity_id' => $package->id,
        ]);

        $package->update(['name' => 'Paket Audit Baru']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'updated',
            'entity_type' => 'package',
            'entity_id' => $package->id,
        ]);

        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        event(new \Illuminate\Auth\Events\Login('web', $user, false));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'login',
            'entity_type' => 'auth',
            'entity_id' => $user->id,
        ]);
    }

    public function test_visa_status_updates_booking_status(): void
    {
        $package = $this->makePackage();
        $booking = $this->makeBooking($package, ['status' => 'confirmed']);
        $visa = \App\Models\Visa::create([
            'pilgrim_id' => $booking->pilgrim_id,
            'booking_id' => $booking->id,
            'type' => 'umrah',
            'status' => 'submitted',
        ]);

        $this->assertEquals('visa_processing', $booking->fresh()->status);

        $visa->update(['status' => 'approved', 'approval_date' => now()->toDateString()]);
        $this->assertEquals('visa_approved', $booking->fresh()->status);

        $visa->update(['status' => 'rejected', 'rejection_reason' => 'Dokumen kurang']);
        $this->assertEquals('visa_rejected', $booking->fresh()->status);
    }

    public function test_portal_and_api_can_download_own_invoice_pdf(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\RequirePair::class);
        $package = $this->makePackage();
        $booking = $this->makeBooking($package);
        $invoice = $this->makeInvoice($booking);
        $pilgrim = \App\Models\Pilgrim::find($booking->pilgrim_id);

        $res = $this->withSession(['portal_pilgrim_id' => $pilgrim->id])
            ->get('/portal/invoices/' . $invoice->id . '/pdf');
        $res->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $res->headers->get('content-type'));

        $other = Pilgrim::factory()->create(['is_active' => true]);
        $this->withSession(['portal_pilgrim_id' => $other->id])
            ->get('/portal/invoices/' . $invoice->id . '/pdf')
            ->assertStatus(404);

        $token = $pilgrim->createToken('pilgrim-app')->plainTextToken;
        $api = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->get('/api/me/invoices/' . $invoice->id . '/pdf');
        $api->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $api->headers->get('content-type'));
    }

    public function test_admin_edit_pages_with_relation_managers_render(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\RequirePair::class);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $package = $this->makePackage();
        $booking = $this->makeBooking($package);
        $lead = \App\Models\Lead::create([
            'name' => 'Calon Jamaah', 'phone' => '08123456789',
            'source' => 'website', 'status' => 'new',
        ]);
        $equipment = \App\Models\Equipment::create([
            'package_id' => $package->id, 'name' => 'Koper', 'type' => 'koper',
            'stock' => 10, 'allocated' => 0,
        ]);
        $visa = \App\Models\Visa::create([
            'pilgrim_id' => $booking->pilgrim_id,
            'booking_id' => $booking->id,
            'type' => 'umrah',
            'status' => 'submitted',
        ]);

        foreach ([
            '/admin/equipment/' . $equipment->id . '/edit',
            '/admin/visas/' . $visa->id . '/edit',
            '/admin/leads/' . $lead->id . '/edit',
            '/admin/check-ins/create',
            '/admin/check-ins',
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertStatus(200, "Gagal render {$url}");
        }
    }

    public function test_payment_approval_threshold_gates_confirmation(): void
    {
        \App\Models\ApprovalThreshold::create([
            'entity_type' => 'payment',
            'min_amount' => 5000000,
            'approver_role' => 'admin',
            'is_active' => true,
        ]);

        $package = $this->makePackage();
        $booking = $this->makeBooking($package);
        $invoice = $this->makeInvoice($booking);
        $payment = Payment::create([
            'payment_number' => Payment::generatePaymentNumberSafe(),
            'invoice_id' => $invoice->id,
            'booking_id' => $booking->id,
            'amount' => 6000000,
            'payment_method' => 'transfer',
            'payment_date' => now(),
            'status' => 'pending',
        ]);

        $service = app(\App\Services\ApprovalService::class);
        $finance = User::factory()->create(['role' => 'finance']);
        $admin = User::factory()->create(['role' => 'admin']);
        $superAdmin = User::factory()->create(['role' => 'super_admin']);

        $this->assertFalse($service->canConfirmPayment($payment, $finance));
        $this->assertTrue($service->canConfirmPayment($payment, $admin));
        $this->assertTrue($service->canConfirmPayment($payment, $superAdmin));
    }

    public function test_admin_pages_render_for_super_admin(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\RequirePair::class);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $urls = [
            '/admin',
            '/admin/bookings',
            '/admin/bookings/create',
            '/admin/pilgrims',
            '/admin/pilgrims/create',
            '/admin/invoices',
            '/admin/invoices/create',
            '/admin/payments',
            '/admin/payments/create',
            '/admin/refunds',
            '/admin/refunds/create',
            '/admin/expense-categories',
            '/admin/approval-thresholds',
            '/admin/currency-rates',
            '/admin/payment-providers',
            '/admin/payment-providers/create',
            '/admin/suppliers',
            '/admin/suppliers/create',
            '/admin/waitlists',
            '/admin/waitlists/create',
            '/admin/settings',
            '/admin/laporan-penjualan',
            '/admin/laporan-keuangan',
            '/admin/laporan-operasional',
            '/admin/leads',
            '/admin/clusters',
            '/admin/visas',
            '/admin/pilgrim-documents',
        ];

        foreach ($urls as $url) {
            $res = $this->actingAs($admin)->get($url);
            $res->assertStatus(200, "Halaman {$url} gagal dirender (status {$res->status()}).");
        }
    }

    public function test_branch_manager_cannot_open_global_finance_pages(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\RequirePair::class);
        $bm = User::factory()->create(['role' => 'branch_manager', 'is_active' => true]);

        $this->actingAs($bm)->get('/admin/laporan-keuangan')->assertStatus(403);
        $this->actingAs($bm)->get('/admin/laporan-penjualan')->assertStatus(403);
    }

    public function test_muthawif_api_login_issues_token(): void
    {
        $muthawif = User::factory()->create([
            'email' => 'muthawif@example.test',
            'password' => 'rahasia123',
            'role' => 'muthawif',
            'is_muthawif' => true,
            'is_active' => true,
        ]);

        $this->postJson('/api/muthawif/login', [
            'email' => 'muthawif@example.test',
            'password' => 'rahasia123',
        ])->assertStatus(200)->assertJsonStructure(['data' => ['token']]);

        $this->postJson('/api/muthawif/login', [
            'email' => 'muthawif@example.test',
            'password' => 'salah',
        ])->assertStatus(401);
    }

    public function test_muthawif_emergency_rejects_pilgrim_outside_cluster(): void
    {
        $package = $this->makePackage();
        $muthawif = User::factory()->create(['role' => 'muthawif', 'is_muthawif' => true, 'is_active' => true]);
        $cluster = Cluster::create([
            'code' => 'CL-TST', 'name' => 'Kloter Test', 'package_id' => $package->id,
            'muthawif_id' => $muthawif->id, 'capacity' => 10, 'booked_count' => 0, 'status' => 'scheduled',
        ]);
        $otherPilgrim = Pilgrim::factory()->create();

        $token = $muthawif->createToken('muthawif-app')->plainTextToken;
        $res = $this->withHeader('Authorization', 'Bearer ' . $token)->postJson('/api/muthawif/emergency', [
            'cluster_id' => $cluster->id,
            'pilgrim_id' => $otherPilgrim->id,
            'type' => 'medical',
            'description' => 'Pingsan',
            'priority' => 'high',
        ]);

        $res->assertStatus(422);
    }
}
