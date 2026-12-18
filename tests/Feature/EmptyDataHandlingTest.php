<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\ReportTemplate;
use App\Models\TopologyComponent;
use App\Models\User;
use App\Services\WastageExcelService;
use Database\Seeders\ChatbotKnowledgeSeeder;
use Database\Seeders\CoreSystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class EmptyDataHandlingTest extends TestCase
{
    use RefreshDatabase;

    private User $itAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed only baseline system data (zero operational records)
        $this->seed(CoreSystemSeeder::class);
        $this->seed(ChatbotKnowledgeSeeder::class);

        $this->itAdmin = User::where('role', User::ROLE_IT_ADMIN)->firstOrFail();
    }

    public function test_all_workspace_tabs_and_data_explorer_render_cleanly_with_empty_operational_data(): void
    {
        $tabs = [
            'home',
            'dashboard',
            'executive',
            'data_hub',
            'pomec',
            'wastage',
            'lost_breakage',
            'topology',
            'admin',
            'audit',
            'chatbot',
        ];

        foreach ($tabs as $tab) {
            $this->actingAs($this->itAdmin)
                ->get(route('workspace.index', ['tab' => $tab]))
                ->assertOk();
        }

        $this->actingAs($this->itAdmin)
            ->get(route('data-explorer'))
            ->assertOk()
            ->assertSee('Buka PMS Report');
    }

    public function test_executive_view_shows_honest_empty_state_instead_of_zero_percent_and_grey_pie(): void
    {
        $response = $this->actingAs($this->itAdmin)
            ->get(route('workspace.index', ['tab' => 'executive']))
            ->assertOk();

        $response->assertSee('Belum ada data');
        $response->assertSee('Matriks Kepatuhan');
        $response->assertDontSee('id="exec-chart-fo"', false);
        $response->assertSee('id="gm-pomec-empty" class=" absolute inset-0', false);
    }

    public function test_dashboard_and_topology_handle_zero_topology_components_without_red_degraded_ring(): void
    {
        TopologyComponent::query()->delete();

        $this->actingAs($this->itAdmin)
            ->get(route('workspace.index', ['tab' => 'dashboard']))
            ->assertOk()
            ->assertSee('#cbd5e1 0 100%', false)
            ->assertSee('Belum ada komponen infrastruktur terkonfigurasi')
            ->assertDontSee('Semua sistem berjalan normal');

        $this->actingAs($this->itAdmin)
            ->get(route('workspace.index', ['tab' => 'topology']))
            ->assertOk()
            ->assertSee('Belum ada komponen topologi yang terdaftar.');
    }

    public function test_admin_chatbot_shows_empty_turn_copy_and_dash_latency(): void
    {
        $response = $this->actingAs($this->itAdmin)
            ->get(route('workspace.index', ['tab' => 'chatbot']))
            ->assertOk();

        $response->assertSee('Belum ada percakapan tercatat.');
        $response->assertDontSee('Tidak ada — semua pertanyaan dikenali.');
        $response->assertDontSee('0.0 s');
    }

    public function test_chatbot_pomec_and_cross_module_queries_omit_zero_cards_on_empty_database(): void
    {
        $pomecRes = $this->actingAs($this->itAdmin)
            ->postJson(route('chatbot.ask'), [
                'question' => 'Ringkasan pemakaian listrik dan air POMEC bulan ini',
                'track' => 'data',
            ])
            ->assertOk();

        $this->assertSame([], $pomecRes->json('cards'));
        $this->assertStringContainsString('Belum ada pembacaan POMEC', (string) $pomecRes->json('reply'));

        config([
            'hotel.chatbot.provider' => 'ollama',
            'hotel.chatbot.api_key' => null,
            'hotel.chatbot.model' => 'qwen3:4b-instruct',
            'hotel.chatbot.endpoint' => 'http://127.0.0.1:11434/v1/chat/completions',
            'hotel.chatbot.providers' => [],
        ]);
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => (string) json_encode([
                            'intent' => 'cross_analysis',
                            'department' => null,
                            'status' => null,
                            'period' => 'this_month',
                            'metric' => null,
                            'report_code' => null,
                        ]),
                    ],
                ]],
            ]),
        ]);

        $crossRes = $this->actingAs($this->itAdmin)
            ->postJson(route('chatbot.ask'), [
                'question' => 'Analisis korelasi lintas modul bulan ini',
                'track' => 'data',
            ])
            ->assertOk();

        $this->assertStringContainsString('Belum ada data lintas modul', (string) $crossRes->json('reply'));
        $this->assertStringNotContainsString('0 kWh', (string) $crossRes->json('reply'));
        Http::assertSentCount(1);
    }

    public function test_exports_render_explicit_empty_state_when_zero_records_exist(): void
    {
        // POMEC single-utility PDF view with 0 records
        $pomecHtml = view('exports.pomec-pdf', [
            'utilityType' => 'electricity',
            'periodMonth' => now()->format('Y-m'),
            'sections' => ['electricity' => collect()],
            'generatedBy' => $this->itAdmin,
        ])->render();
        $this->assertStringContainsString('Belum ada data untuk periode ini.', $pomecHtml);

        // Department Report PDF view with 0 rows_data
        $dept = Department::where('code', 'FIN')->firstOrFail();
        $template = ReportTemplate::where('code', 'FIN-RECON')->firstOrFail();
        $report = DepartmentReport::create([
            'report_code' => 'FIN-EMPTY-001',
            'department_id' => $dept->id,
            'report_template_id' => $template->id,
            'created_by' => $this->itAdmin->id,
            'title' => 'Empty Test Report',
            'period_type' => 'daily',
            'period_date' => now()->toDateString(),
            'rows_data' => [],
            'status' => DepartmentReport::STATUS_DRAFT,
        ])->load(['department', 'template', 'creator', 'reviewer']);

        $deptHtml = view('exports.department-report-pdf', ['report' => $report])->render();
        $this->assertStringContainsString('Belum ada baris data pada laporan ini.', $deptHtml);

        // Wastage Excel export with 0 records
        $streamed = app(WastageExcelService::class)->exportExcel(now()->format('Y-m'));
        $tmpPath = tempnam(sys_get_temp_dir(), 'wst_empty_');
        ob_start();
        $streamed->sendContent();
        file_put_contents($tmpPath, (string) ob_get_clean());

        $sheet = IOFactory::load($tmpPath)->getActiveSheet();
        @unlink($tmpPath);

        $this->assertSame('Belum ada data wastage untuk periode ini.', (string) $sheet->getCell('A4')->getValue());
    }
}
