<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Services\XlsxReaderService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class XlsxStudentImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_xlsx_reader_parses_shared_inline_sparse_date_and_relationship_cells(): void
    {
        $workbook = $this->zipEntries([
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
                .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<workbookPr/><sheets><sheet name="Students" sheetId="1" r:id="rId7"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId7" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
                .' Target="worksheets/students.xml"/></Relationships>',
            'xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="4" uniqueCount="4">'
                .'<si><t>first_name</t></si>'
                .'<si><r><t>last</t></r><r><t>_name</t></r></si>'
                .'<si><t>Abebe</t></si>'
                .'<si><t>Tesfaye</t></si>'
                .'</sst>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy-mm-dd"/></numFmts>'
                .'<cellXfs count="4">'
                .'<xf numFmtId="0"/><xf numFmtId="14"/><xf numFmtId="164"/><xf numFmtId="2"/>'
                .'</cellXfs></styleSheet>',
            'xl/worksheets/students.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
                .'<row r="1">'
                .'<c r="A1" t="s"><v>0</v></c>'
                .'<c r="C1" t="s"><v>1</v></c>'
                .'<c r="E1" t="inlineStr"><is><t>gender</t></is></c>'
                .'<c r="F1" t="inlineStr"><is><t>date_of_birth</t></is></c>'
                .'</row>'
                .'<row r="2">'
                .'<c r="A2" t="s"><v>2</v></c>'
                .'<c r="C2" t="s"><v>3</v></c>'
                .'<c r="E2" t="inlineStr"><is><t>male</t></is></c>'
                .'<c r="F2" s="1"><v>40645</v></c>'
                .'</row>'
                .'<row r="4">'
                .'<c r="A4" t="inlineStr"><is><t>Sara</t></is></c>'
                .'<c r="C4" t="str"><f>CONCAT("Has","san")</f><v>Hassan</v></c>'
                .'<c r="E4" t="inlineStr"><is><t>female</t></is></c>'
                .'<c r="F4" s="2"><v>40678</v></c>'
                .'</row>'
                .'</sheetData></worksheet>',
        ]);

        $rows = app(XlsxReaderService::class)->parse($workbook);

        $this->assertSame([
            ['first_name', '', 'last_name', '', 'gender', 'date_of_birth'],
            ['Abebe', '', 'Tesfaye', '', 'male', '2011-04-12'],
            ['Sara', '', 'Hassan', '', 'female', '2011-05-15'],
        ], $rows);
    }

    public function test_xlsx_template_and_wizard_import_flow_and_legacy_route(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');

        $template = $this->actingAs($registrar)->get(route('students.import.template', ['format' => 'xlsx']));
        $template->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            strtolower((string) $template->headers->get('content-type'))
        );
        $this->assertStringContainsString(
            'students-import-template.xlsx',
            (string) $template->headers->get('content-disposition')
        );
        $entries = $this->readZipEntries((string) $template->getContent());
        $this->assertArrayHasKey('xl/workbook.xml', $entries);
        $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $entries);
        $this->assertStringContainsString('first_name', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('registration_number', $entries['xl/worksheets/sheet1.xml']);
        $this->assertStringContainsString('REG-0001', $entries['xl/worksheets/sheet1.xml']);
        $this->assertSame([
            ['first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'grade', 'section', 'admission_category', 'roll_number', 'guardian_name', 'guardian_phone', 'guardian_relationship', 'registration_number'],
            ['Abebe', 'Kebede', 'Tesfaye', 'male', '2011-04-12', '9', 'A', 'regular', '001', 'Almaz Tesfaye', '+251911000000', 'mother', 'REG-0001'],
        ], app(XlsxReaderService::class)->parse((string) $template->getContent()));

        $workbook = $this->inlineWorkbook([
            ['First Name', 'Last Name', 'Gender', 'Date of Birth', 'Grade', 'Section', 'Guardian', 'Guardian Phone', 'Registration Number'],
            ['Wizard', 'Excel', 'female', 40645, $structure['grade']->name, $structure['section']->name, 'Excel Guardian', '+251911222333', ' REG-XLSX-1 '],
            ['Bad', 'Excel', 'unknown', 40645, 'Grade 999', $structure['section']->name, '', '', 'REG-XLSX-BAD'],
        ], [3]);

        $analyze = $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('students.xlsx', $workbook),
        ]);
        $analyze->assertRedirect();
        $analyze->assertSessionHas('success', 'Excel uploaded. Map each column to a student field, then preview the import.');
        $token = $this->tokenFromLocation((string) $analyze->headers->get('Location'));

        $this->actingAs($registrar)
            ->get(route('students.import.form', ['token' => $token]))
            ->assertOk()
            ->assertSee('Map columns')
            ->assertSee('First Name')
            ->assertSee('value="first_name" selected', false)
            ->assertSee('value="registration_number" selected', false);

        $mapping = [
            0 => 'first_name',
            1 => 'last_name',
            2 => 'gender',
            3 => 'date_of_birth',
            4 => 'grade',
            5 => 'section',
            6 => 'guardian_name',
            7 => 'guardian_phone',
            8 => 'registration_number',
        ];

        $this->actingAs($registrar)->post(route('students.import.preview'), [
            'token' => $token,
            'mapping' => $mapping,
        ])->assertRedirect(route('students.import.form', ['token' => $token]))
            ->assertSessionHas('success');

        $this->assertSame(0, Student::withoutGlobalScopes()->count());

        $this->actingAs($registrar)
            ->get(route('students.import.form', ['token' => $token]))
            ->assertOk()
            ->assertSee('Wizard Excel')
            ->assertSee('Bad Excel')
            ->assertSee('grade “Grade 999” was not found.')
            ->assertSee('Import 1 valid student(s)');

        $this->actingAs($registrar)->post(route('students.import.confirm'), ['token' => $token])
            ->assertRedirect(route('students.index'))
            ->assertSessionHas('warning');

        $warning = (string) session('warning');
        $this->assertStringContainsString('1 student(s) imported.', $warning);
        $this->assertStringContainsString('1 row(s) failed.', $warning);

        $student = Student::withoutGlobalScopes()->where('first_name', 'Wizard')->firstOrFail();
        $this->assertSame('Excel', $student->last_name);
        $this->assertSame('2011-04-12', $student->date_of_birth?->format('Y-m-d'));
        $this->assertSame('REG-XLSX-1', $student->registration_number);
        $this->assertSame($school->id, $student->school_id);

        $enrollment = StudentEnrollment::withoutGlobalScopes()
            ->where('student_id', $student->id)
            ->where('status', 'active')
            ->firstOrFail();
        $this->assertSame($structure['year']->id, $enrollment->academic_year_id);
        $this->assertSame($structure['grade']->id, $enrollment->grade_level_id);
        $this->assertSame($structure['section']->id, $enrollment->section_id);

        $guardian = $student->guardians()->where('phone', '+251911222333')->firstOrFail();
        $this->assertSame('Excel Guardian', $guardian->full_name);

        $audit = AuditLog::query()->where('action', 'student.imported')->firstOrFail();
        $this->assertSame('Imported 1 student(s) from Excel', $audit->description);
        $this->assertSame('xlsx', $audit->new_values['source_format'] ?? null);

        $this->actingAs($registrar)->get(route('students.import.errors', $token))->assertNotFound();
        $this->actingAs($registrar)->post(route('students.import.confirm'), ['token' => $token])->assertNotFound();

        $legacyWorkbook = $this->inlineWorkbook([
            ['first_name', 'last_name', 'gender', 'date_of_birth', 'grade', 'section', 'registration_number'],
            ['Legacy', 'Excel', 'male', 40645, $structure['grade']->name, $structure['section']->name, 'REG-LEGACY-1'],
        ], [3]);

        $this->actingAs($registrar)->post(route('students.import'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('legacy.xlsx', $legacyWorkbook),
        ])->assertRedirect(route('students.index'))
            ->assertSessionHas('success', '1 student(s) imported.');

        $legacy = Student::withoutGlobalScopes()->where('first_name', 'Legacy')->firstOrFail();
        $this->assertSame('REG-LEGACY-1', $legacy->registration_number);
        $this->assertSame('2011-04-12', $legacy->date_of_birth?->format('Y-m-d'));
        $this->assertTrue(AuditLog::query()
            ->where('action', 'student.imported')
            ->where('description', 'Imported 1 student(s) from Excel')
            ->exists());
    }

    public function test_xlsx_upload_rejects_malformed_or_unsupported_workbooks_without_writing_records(): void
    {
        $this->seedAccessControl();

        $school = School::factory()->create();
        $structure = $this->academicSetup($school);
        $registrar = $this->userWithRole($school, 'registrar');

        $missingSheet = $this->zipEntries([
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
                .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="Students" sheetId="1" r:id="rId1"/></sheets></workbook>',
        ]);

        $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('missing-sheet.xlsx', $missingSheet),
        ])->assertSessionHasErrors('file');

        $invalidXml = $this->zipEntries([
            'xl/workbook.xml' => '<workbook><broken',
        ]);

        $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('invalid-xml.xlsx', $invalidXml),
        ])->assertSessionHasErrors('file');

        $emptyRows = $this->inlineWorkbook([], []);

        $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('empty.xlsx', $emptyRows),
        ])->assertSessionHasErrors('file');

        $legacyXls = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 128);

        $this->actingAs($registrar)->post(route('students.import.analyze'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('legacy.xls', $legacyXls),
        ])->assertSessionHasErrors('file');

        $this->actingAs($registrar)->post(route('students.import'), [
            'academic_year_id' => $structure['year']->id,
            'file' => UploadedFile::fake()->createWithContent('broken.xlsx', $invalidXml),
        ])->assertSessionHas('error');

        $this->assertSame(0, Student::withoutGlobalScopes()->count());
    }

    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<int>  $dateColumns
     */
    private function inlineWorkbook(array $rows, array $dateColumns): string
    {
        $rowXml = '';

        foreach ($rows as $rowIndex => $row) {
            $cells = '';

            foreach (array_values($row) as $columnIndex => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $reference = $this->columnLetter($columnIndex + 1).($rowIndex + 1);

                if (is_numeric($value) && in_array($columnIndex, $dateColumns, true)) {
                    $cells .= '<c r="'.$reference.'" s="1"><v>'.$value.'</v></c>';

                    continue;
                }

                $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cells .= '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'.$escaped.'</t></is></c>';
            }

            $rowXml .= '<row r="'.($rowIndex + 1).'">'.$cells.'</row>';
        }

        return $this->zipEntries([
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
                .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="Students" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
                .' Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8"?>'
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<sheetData>'.$rowXml.'</sheetData></worksheet>',
        ]);
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function zipEntries(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'iems_xlsx_test_');
        $this->assertNotFalse($path);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $this->assertTrue($zip->close());
        $binary = (string) file_get_contents($path);
        @unlink($path);

        return $binary;
    }

    /**
     * @return array<string, string>
     */
    private function readZipEntries(string $binary): array
    {
        $path = tempnam(sys_get_temp_dir(), 'iems_xlsx_test_');
        $this->assertNotFalse($path);
        file_put_contents($path, $binary);

        $entries = [];
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            $entries[$name] = (string) $zip->getFromIndex($index);
        }

        $zip->close();
        @unlink($path);

        return $entries;
    }

    private function columnLetter(int $index): string
    {
        $letters = '';

        while ($index > 0) {
            $remainder = ($index - 1) % 26;
            $letters = chr(65 + $remainder).$letters;
            $index = intdiv($index - 1, 26);
        }

        return $letters;
    }

    private function tokenFromLocation(string $location): string
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return (string) ($query['token'] ?? '');
    }
}
