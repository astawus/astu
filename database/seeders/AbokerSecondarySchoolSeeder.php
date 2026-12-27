<?php

namespace Database\Seeders;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamQuestion;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\LibraryTitle;
use App\Models\LmsCategory;
use App\Models\Payment;
use App\Models\QuestionOption;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\ResultApproval;
use App\Models\Role;
use App\Models\School;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentResponse;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\TimetableSession;
use App\Models\User;
use App\Services\FinanceService;
use App\Services\LibraryService;
use App\Services\LmsAccessService;
use App\Services\SchoolProvisioner;
use App\Services\StudentAdmissionService;
use Database\Seeders\Concerns\SeedsAnalyticsDemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Local-only sample data for Aboker Secondary School.
 *
 * Run explicitly with:
 *   php artisan db:seed --class=AbokerSecondarySchoolSeeder
 *
 * The seeder is idempotent and refuses to run in production.
 */
class AbokerSecondarySchoolSeeder extends Seeder
{
    use SeedsAnalyticsDemoData;

    public const SCHOOL_CODE = 'ABOKER';

    public const DEMO_PASSWORD = 'Aboker@Demo2026';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('AbokerSecondarySchoolSeeder is local/demo sample data only and will not run in production.');

            return;
        }

        if (! Role::query()->where('slug', 'school_admin')->exists()) {
            $this->call(AccessControlSeeder::class);
        }

        DB::transaction(function (): void {
            $school = $this->ensureSchool();
            $admin = $this->ensureAdmin($school);
            $staff = $this->ensureStaffAccounts($school);

            $academic = $this->seedAcademicStructure($school);
            $teacherData = $this->seedTeachers($school, $academic);
            $studentData = $this->seedStudents($school, $academic, $admin, $staff);
            $this->seedFinance($school, $academic, $studentData, $staff['finance']);
            $this->seedLms($school, $academic, $teacherData, $studentData, $admin);
            $this->seedExams($school, $academic, $studentData, $teacherData, $admin);
            $this->seedAttendance($school, $academic, $studentData, $teacherData);
            $this->seedTimetable($school, $academic, $teacherData);
            $this->seedLibrary($school, $studentData, $staff['librarian']);
            $this->seedAnnouncements($school, $admin);
            $this->seedAnalyticsDemoData($school, $academic, $teacherData, $studentData, $admin);
        });

        $this->command?->info('Aboker Secondary School sample data is ready.');
        $this->command?->line('Demo password for all seeded accounts: '.self::DEMO_PASSWORD);
    }

    protected function ensureSchool(): School
    {
        $school = School::withTrashed()->where('code', self::SCHOOL_CODE)->first();

        if ($school) {
            if ($school->trashed()) {
                $school->restore();
            }

            return $school;
        }

        return app(SchoolProvisioner::class)->register([
            'name' => 'Aboker Secondary School',
            'code' => self::SCHOOL_CODE,
            'slug' => 'aboker-secondary-school',
            'registration_number' => 'OR-ABOKER-0042',
            'type' => 'secondary',
            'description' => 'Local demonstration secondary school with grades 7 to 12.',
            'established_year' => 2004,
            'region' => 'Sidama',
            'zone' => 'Hawassa',
            'woreda' => 'Hawassa',
            'city' => 'Hawassa',
            'address' => 'Aboker Area, Hawassa',
            'telephone' => '+251461100042',
            'official_email' => 'info@aboker.school.test',
            'principal_name' => 'Aboker School Administration',
            'admin_name' => 'Aboker School Admin',
            'admin_username' => 'aboker.admin',
            'admin_email' => 'admin@aboker.school.test',
            'admin_phone' => '+251922300001',
            'admin_password' => self::DEMO_PASSWORD,
        ])['school'];
    }

    protected function ensureAdmin(School $school): User
    {
        return $this->ensureUserAccount($school, [
            'name' => 'Aboker School Admin',
            'username' => 'aboker.admin',
            'email' => 'admin@aboker.school.test',
            'phone' => '+251922300001',
        ], 'school_admin');
    }

    /**
     * @return array{registrar: User, finance: User, librarian: User}
     */
    protected function ensureStaffAccounts(School $school): array
    {
        return [
            'registrar' => $this->ensureUserAccount($school, [
                'name' => 'Aboker Registrar',
                'username' => 'aboker.registrar',
                'email' => 'registrar@aboker.school.test',
                'phone' => '+251922300002',
            ], 'registrar'),
            'finance' => $this->ensureUserAccount($school, [
                'name' => 'Aboker Finance Officer',
                'username' => 'aboker.finance',
                'email' => 'finance@aboker.school.test',
                'phone' => '+251922300003',
            ], 'finance_officer'),
            'librarian' => $this->ensureUserAccount($school, [
                'name' => 'Aboker Librarian',
                'username' => 'aboker.librarian',
                'email' => 'librarian@aboker.school.test',
                'phone' => '+251922300004',
            ], 'librarian'),
        ];
    }

    /**
     * @param  array{name: string, username: string, email: string, phone?: ?string}  $attributes
     */
    protected function ensureUserAccount(School $school, array $attributes, string $roleSlug): User
    {
        $user = User::query()->where('username', $attributes['username'])->first()
            ?? User::query()->where('email', $attributes['email'])->first();

        if (! $user) {
            $user = new User;
        }

        $user->fill([
            'school_id' => $school->id,
            'name' => $attributes['name'],
            'username' => $attributes['username'],
            'email' => $attributes['email'],
            'phone' => $attributes['phone'] ?? null,
            'status' => 'active',
            'must_change_password' => false,
            'locale' => 'en',
        ]);

        $currentHash = $user->getAuthPassword();

        if (! $user->exists || ! is_string($currentHash) || $currentHash === '' || ! Hash::check(self::DEMO_PASSWORD, $currentHash)) {
            $user->password = Hash::make(self::DEMO_PASSWORD);
        }

        $user->save();

        $roleId = Role::query()->where('slug', $roleSlug)->value('id');

        if ($roleId === null) {
            throw new \RuntimeException("Required role [{$roleSlug}] is missing. Run AccessControlSeeder first.");
        }

        $exists = DB::table('user_roles')
            ->where('user_id', $user->id)
            ->where('role_id', $roleId)
            ->where('school_id', $school->id)
            ->exists();

        if (! $exists) {
            DB::table('user_roles')->insert([
                'user_id' => $user->id,
                'role_id' => $roleId,
                'school_id' => $school->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user->fresh();
    }

    /**
     * @return array{
     *     year: AcademicYear,
     *     terms: array<string, AcademicTerm>,
     *     grades: array<int, GradeLevel>,
     *     classrooms: array<int, Classroom>,
     *     sections: array<int, Section>,
     *     subjects: array<string, Subject>
     * }
     */
    protected function seedAcademicStructure(School $school): array
    {
        $year = AcademicYear::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'name' => '2026/2027',
        ]);
        $year->fill([
            'start_date' => '2026-09-07',
            'end_date' => '2027-06-30',
            'is_current' => true,
            'status' => 'active',
        ])->save();

        $termSpecs = [
            'term1' => ['name' => 'Term 1', 'sequence' => 1, 'start_date' => '2026-09-07', 'end_date' => '2027-01-15', 'is_current' => true],
            'term2' => ['name' => 'Term 2', 'sequence' => 2, 'start_date' => '2027-01-18', 'end_date' => '2027-04-02', 'is_current' => false],
            'term3' => ['name' => 'Term 3', 'sequence' => 3, 'start_date' => '2027-04-05', 'end_date' => '2027-06-30', 'is_current' => false],
        ];
        $terms = [];

        foreach ($termSpecs as $key => $spec) {
            $term = AcademicTerm::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'academic_year_id' => $year->id,
                'sequence' => $spec['sequence'],
            ]);
            $term->fill($spec)->save();
            $terms[$key] = $term;
        }

        $grades = [];

        foreach (range(7, 12) as $level) {
            $grade = GradeLevel::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'level' => $level,
            ]);
            $grade->fill([
                'name' => 'Grade '.$level,
                'status' => 'active',
            ])->save();
            $grades[$level] = $grade;
        }

        $classrooms = [];

        foreach ($grades as $level => $grade) {
            $roomNumber = 100 + ($level - 6);
            $classroom = Classroom::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'name' => 'Room '.$roomNumber,
            ]);
            $classroom->fill([
                'capacity' => 40,
                'location' => $level <= 9 ? 'Block A' : 'Block B',
            ])->save();
            $classrooms[$level] = $classroom;
        }

        $sections = [];

        foreach ($grades as $level => $grade) {
            $section = Section::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'grade_level_id' => $grade->id,
                'name' => 'A',
            ]);
            $section->fill([
                'capacity' => 40,
                'classroom_id' => $classrooms[$level]->id,
            ])->save();
            $sections[$level] = $section;
        }

        $subjectSpecs = [
            'MATH' => ['name' => 'Mathematics', 'credit' => 5, 'description' => 'Number systems, algebra, geometry and data handling.'],
            'ENG' => ['name' => 'English Language', 'credit' => 5, 'description' => 'Reading, writing, grammar and oral communication.'],
            'PHY' => ['name' => 'Physics', 'credit' => 4, 'description' => 'Mechanics, electricity, waves and practical investigations.'],
            'CHE' => ['name' => 'Chemistry', 'credit' => 4, 'description' => 'Matter, reactions, laboratory safety and chemical calculations.'],
            'BIO' => ['name' => 'Biology', 'credit' => 4, 'description' => 'Cells, human biology, ecology and laboratory observation.'],
            'HIS' => ['name' => 'History', 'credit' => 3, 'description' => 'Ethiopian and world history with source analysis.'],
            'GEO' => ['name' => 'Geography', 'credit' => 3, 'description' => 'Physical, human and regional geography of Ethiopia and the world.'],
            'AMH' => ['name' => 'Amharic', 'credit' => 3, 'description' => 'Language, literature and composition skills.'],
        ];
        $subjects = [];

        foreach ($subjectSpecs as $code => $spec) {
            $subject = Subject::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'code' => $code,
            ]);
            $subject->fill([
                'grade_level_id' => null,
                'name' => $spec['name'],
                'category' => 'Core',
                'description' => $spec['description'],
                'credit' => $spec['credit'],
                'max_marks' => 100,
                'pass_marks' => 50,
                'status' => 'active',
            ])->save();
            $subjects[$code] = $subject;
        }

        return [
            'year' => $year,
            'terms' => $terms,
            'grades' => $grades,
            'classrooms' => $classrooms,
            'sections' => $sections,
            'subjects' => $subjects,
        ];
    }

    /**
     * @param  array<string, mixed>  $academic
     * @return array<string, array{teacher: Teacher, user: User}>
     */
    protected function seedTeachers(School $school, array $academic): array
    {
        $specs = [
            'MATH' => ['first' => 'Abebe', 'middle' => 'Tesfaye', 'last' => 'Worku', 'gender' => 'male', 'username' => 'aboker.teacher', 'email' => 'teacher@aboker.school.test', 'qualification' => 'BSc in Mathematics', 'specialization' => 'Mathematics'],
            'ENG' => ['first' => 'Fatuma', 'middle' => 'Ali', 'last' => 'Hussein', 'gender' => 'female', 'username' => 'aboker.teacher2', 'email' => 'teacher2@aboker.school.test', 'qualification' => 'BA in English', 'specialization' => 'English Language'],
            'PHY' => ['first' => 'Dawit', 'middle' => 'Bekele', 'last' => 'Tolera', 'gender' => 'male', 'username' => 'aboker.teacher3', 'email' => 'teacher3@aboker.school.test', 'qualification' => 'BSc in Physics', 'specialization' => 'Physics'],
            'CHE' => ['first' => 'Hana', 'middle' => 'Girma', 'last' => 'Lemma', 'gender' => 'female', 'username' => 'aboker.teacher4', 'email' => 'teacher4@aboker.school.test', 'qualification' => 'BSc in Chemistry', 'specialization' => 'Chemistry'],
            'BIO' => ['first' => 'Samuel', 'middle' => 'Tadesse', 'last' => 'Bekele', 'gender' => 'male', 'username' => 'aboker.teacher5', 'email' => 'teacher5@aboker.school.test', 'qualification' => 'BSc in Biology', 'specialization' => 'Biology'],
            'HIS' => ['first' => 'Meron', 'middle' => 'Kebede', 'last' => 'Desta', 'gender' => 'female', 'username' => 'aboker.teacher6', 'email' => 'teacher6@aboker.school.test', 'qualification' => 'BA in History', 'specialization' => 'History'],
            'GEO' => ['first' => 'Yonas', 'middle' => 'Desta', 'last' => 'Ayele', 'gender' => 'male', 'username' => 'aboker.teacher7', 'email' => 'teacher7@aboker.school.test', 'qualification' => 'BA in Geography', 'specialization' => 'Geography'],
            'AMH' => ['first' => 'Selamawit', 'middle' => 'Haile', 'last' => 'Gebre', 'gender' => 'female', 'username' => 'aboker.teacher8', 'email' => 'teacher8@aboker.school.test', 'qualification' => 'BA in Amharic', 'specialization' => 'Amharic'],
        ];

        $year = $academic['year'];
        $sections = $academic['sections'];
        $subjects = $academic['subjects'];
        $teachers = [];
        $index = 0;

        foreach ($specs as $code => $spec) {
            $index++;
            $employeeNo = sprintf('TCH-ABOKER-%03d', $index);
            $user = $this->ensureUserAccount($school, [
                'name' => trim($spec['first'].' '.$spec['last']),
                'username' => $spec['username'],
                'email' => $spec['email'],
                'phone' => sprintf('+25193340%04d', $index),
            ], 'teacher');

            $teacher = Teacher::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'employee_no' => $employeeNo,
            ]);
            $teacher->fill([
                'user_id' => $user->id,
                'first_name' => $spec['first'],
                'middle_name' => $spec['middle'],
                'last_name' => $spec['last'],
                'gender' => $spec['gender'],
                'phone' => sprintf('+25193340%04d', $index),
                'email' => $spec['email'],
                'address' => 'Hawassa, Sidama',
                'qualification' => $spec['qualification'],
                'specialization' => $spec['specialization'],
                'employment_date' => '2023-09-01',
                'status' => 'active',
            ])->save();

            $teachers[$code] = ['teacher' => $teacher, 'user' => $user];

            foreach ($sections as $level => $section) {
                TeacherAssignment::withoutGlobalScopes()->updateOrCreate(
                    [
                        'teacher_id' => $teacher->id,
                        'subject_id' => $subjects[$code]->id,
                        'section_id' => $section->id,
                        'academic_year_id' => $year->id,
                    ],
                    [
                        'school_id' => $school->id,
                        'grade_level_id' => $academic['grades'][$level]->id,
                    ],
                );
            }
        }

        $classTeachers = [
            7 => 'MATH',
            8 => 'ENG',
            9 => 'PHY',
            10 => 'CHE',
            11 => 'BIO',
            12 => 'HIS',
        ];

        foreach ($classTeachers as $level => $code) {
            $sections[$level]->update(['class_teacher_id' => $teachers[$code]['teacher']->id]);
        }

        return $teachers;
    }

    /**
     * @param  array<string, mixed>  $academic
     * @return array{
     *     by_grade: array<int, array<int, Student>>,
     *     guardians: array<int, Guardian>,
     *     demo_student: Student,
     *     second_student: Student,
     *     student_user: User,
     *     second_student_user: User,
     *     parent_user: User
     * }
     */
    protected function seedStudents(School $school, array $academic, User $admin, array $staff): array
    {
        $studentSpecs = [
            7 => [
                ['first' => 'Abel', 'last' => 'Tesfaye', 'gender' => 'male'],
                ['first' => 'Bethel', 'last' => 'Alemu', 'gender' => 'female'],
                ['first' => 'Dawit', 'last' => 'Kebede', 'gender' => 'male'],
                ['first' => 'Eden', 'last' => 'Girma', 'gender' => 'female'],
                ['first' => 'Fikadu', 'last' => 'Bekele', 'gender' => 'male'],
            ],
            8 => [
                ['first' => 'Gedion', 'last' => 'Mekonnen', 'gender' => 'male'],
                ['first' => 'Hanna', 'last' => 'Tadesse', 'gender' => 'female'],
                ['first' => 'Ismael', 'last' => 'Ahmed', 'gender' => 'male'],
                ['first' => 'Kalkidan', 'last' => 'Desta', 'gender' => 'female'],
                ['first' => 'Lidiya', 'last' => 'Solomon', 'gender' => 'female'],
            ],
            9 => [
                ['first' => 'Liya', 'last' => 'Bekele', 'gender' => 'female'],
                ['first' => 'Nahom', 'last' => 'Girma', 'gender' => 'male'],
                ['first' => 'Obsa', 'last' => 'Lemma', 'gender' => 'male'],
                ['first' => 'Rahel', 'last' => 'Tesfaye', 'gender' => 'female'],
                ['first' => 'Samrawit', 'last' => 'Alemu', 'gender' => 'female'],
            ],
            10 => [
                ['first' => 'Tariku', 'last' => 'Bekele', 'gender' => 'male'],
                ['first' => 'Tsion', 'last' => 'Kebede', 'gender' => 'female'],
                ['first' => 'Umer', 'last' => 'Ali', 'gender' => 'male'],
                ['first' => 'Winta', 'last' => 'Girma', 'gender' => 'female'],
                ['first' => 'Yared', 'last' => 'Desta', 'gender' => 'male'],
            ],
            11 => [
                ['first' => 'Zewditu', 'last' => 'Haile', 'gender' => 'female'],
                ['first' => 'Bereket', 'last' => 'Tadesse', 'gender' => 'male'],
                ['first' => 'Chaltu', 'last' => 'Bekele', 'gender' => 'female'],
                ['first' => 'Daniel', 'last' => 'Mekonnen', 'gender' => 'male'],
                ['first' => 'Eleni', 'last' => 'Girma', 'gender' => 'female'],
            ],
            12 => [
                ['first' => 'Feyisa', 'last' => 'Lemma', 'gender' => 'male'],
                ['first' => 'Genet', 'last' => 'Alemu', 'gender' => 'female'],
                ['first' => 'Henok', 'last' => 'Tesfaye', 'gender' => 'male'],
                ['first' => 'Iman', 'last' => 'Ahmed', 'gender' => 'female'],
                ['first' => 'Jemal', 'last' => 'Bekele', 'gender' => 'male'],
            ],
        ];

        $guardianFirstNames = [
            'Tesfaye', 'Alemnesh', 'Bekele', 'Tigist', 'Mekonnen',
            'Meseret', 'Solomon', 'Rahel', 'Girma', 'Mulu',
            'Tadesse', 'Selam', 'Kebede', 'Hirut', 'Desta',
        ];

        $admission = app(StudentAdmissionService::class);
        $byGrade = [];
        $guardians = [];
        $globalIndex = 0;

        foreach ($studentSpecs as $level => $specs) {
            foreach ($specs as $position => $spec) {
                $globalIndex++;
                $dob = sprintf(
                    '%04d-%02d-%02d',
                    2026 - ($level + 6),
                    1 + (($level + $position) % 12),
                    5 + (($position * 3 + $level) % 20),
                );
                $phone = sprintf('+25191120%04d', $globalIndex);

                $student = Student::withoutGlobalScopes()
                    ->where('school_id', $school->id)
                    ->where('first_name', $spec['first'])
                    ->where('last_name', $spec['last'])
                    ->whereDate('date_of_birth', $dob)
                    ->first();

                if (! $student) {
                    $student = $admission->admit([
                        'first_name' => $spec['first'],
                        'last_name' => $spec['last'],
                        'gender' => $spec['gender'],
                        'date_of_birth' => $dob,
                        'nationality' => 'Ethiopian',
                        'language' => 'English',
                        'region' => 'Sidama',
                        'zone' => 'Hawassa',
                        'woreda' => 'Hawassa',
                        'city' => 'Hawassa',
                        'address' => 'Aboker Area, Hawassa',
                        'living_with' => 'parents',
                        'household_size' => 5,
                        'residence_type' => 'urban',
                        'admission_date' => '2026-09-07',
                        'academic_year_id' => $academic['year']->id,
                        'grade_level_id' => $academic['grades'][$level]->id,
                        'section_id' => $academic['sections'][$level]->id,
                        'roll_number' => sprintf('%dA-%02d', $level, $position + 1),
                        'admission_category' => 'regular',
                    ], $school->id);
                } elseif (! StudentEnrollment::withoutGlobalScopes()
                    ->where('student_id', $student->id)
                    ->where('status', 'active')
                    ->exists()) {
                    $admission->enroll($student, [
                        'academic_year_id' => $academic['year']->id,
                        'grade_level_id' => $academic['grades'][$level]->id,
                        'section_id' => $academic['sections'][$level]->id,
                        'roll_number' => sprintf('%dA-%02d', $level, $position + 1),
                        'enrolled_on' => '2026-09-07',
                    ]);
                }

                $guardian = $admission->linkGuardian($student, [
                    'full_name' => $guardianFirstNames[($globalIndex + 4) % count($guardianFirstNames)].' '.$spec['last'],
                    'phone' => $phone,
                    'alt_phone' => null,
                    'email' => null,
                    'address' => 'Hawassa, Sidama',
                    'language' => 'English',
                    'preferred_channel' => 'sms',
                    'relationship' => $position % 2 === 0 ? 'father' : 'mother',
                    'verified' => true,
                    'is_primary' => true,
                    'is_emergency' => true,
                ]);

                $byGrade[$level][] = $student;
                $guardians[$student->id] = $guardian;
            }
        }

        $demoStudent = $byGrade[9][0];
        $secondStudent = $byGrade[9][1];

        $studentUser = $this->ensureUserAccount($school, [
            'name' => $demoStudent->fullName(),
            'username' => 'aboker.student',
            'email' => 'student@aboker.school.test',
            'phone' => '+251944500001',
        ], 'student');
        $demoStudent->update(['user_id' => $studentUser->id]);

        $secondStudentUser = $this->ensureUserAccount($school, [
            'name' => $secondStudent->fullName(),
            'username' => 'aboker.student2',
            'email' => 'student2@aboker.school.test',
            'phone' => '+251944500002',
        ], 'student');
        $secondStudent->update(['user_id' => $secondStudentUser->id]);

        $parentUser = $this->ensureUserAccount($school, [
            'name' => $guardians[$demoStudent->id]->full_name,
            'username' => 'aboker.parent',
            'email' => 'parent@aboker.school.test',
            'phone' => '+251944500003',
        ], 'parent');
        $guardians[$demoStudent->id]->update(['user_id' => $parentUser->id]);

        return [
            'by_grade' => $byGrade,
            'guardians' => $guardians,
            'demo_student' => $demoStudent,
            'second_student' => $secondStudent,
            'student_user' => $studentUser,
            'second_student_user' => $secondStudentUser,
            'parent_user' => $parentUser,
        ];
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array<string, mixed>  $studentData
     */
    protected function seedFinance(School $school, array $academic, array $studentData, User $financeUser): void
    {
        $year = $academic['year'];

        $types = [
            'TUITION' => ['name' => 'Tuition Fee', 'category' => 'tuition'],
            'REGISTRATION' => ['name' => 'Registration Fee', 'category' => 'registration'],
        ];
        $feeTypes = [];

        foreach ($types as $code => $spec) {
            $feeType = FeeType::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'code' => $code,
            ]);
            $feeType->fill([
                'name' => $spec['name'],
                'category' => $spec['category'],
                'is_active' => true,
            ])->save();
            $feeTypes[$code] = $feeType;
        }

        $registration = FeeStructure::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'fee_type_id' => $feeTypes['REGISTRATION']->id,
            'academic_year_id' => $year->id,
            'grade_level_id' => null,
            'name' => 'Registration Fee 2026/2027',
        ]);
        $registration->fill([
            'amount' => 300,
            'currency' => 'ETB',
            'billing_period' => 'once',
            'due_date' => '2026-09-30',
            'is_active' => true,
        ])->save();

        $tuitionAmounts = [7 => 2400, 8 => 2400, 9 => 2800, 10 => 2800, 11 => 3200, 12 => 3200];

        foreach ($tuitionAmounts as $level => $amount) {
            $structure = FeeStructure::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'fee_type_id' => $feeTypes['TUITION']->id,
                'academic_year_id' => $year->id,
                'grade_level_id' => $academic['grades'][$level]->id,
                'name' => 'Tuition Fee - Grade '.$level.' 2026/2027',
            ]);
            $structure->fill([
                'amount' => $amount,
                'currency' => 'ETB',
                'billing_period' => 'annual',
                'due_date' => '2026-10-31',
                'is_active' => true,
            ])->save();
        }

        app(FinanceService::class)->generateInvoices($school, $year);

        $demoStudent = $studentData['demo_student'];
        $registrationInvoice = Invoice::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('student_id', $demoStudent->id)
            ->where('description', 'Registration Fee 2026/2027')
            ->first();

        if ($registrationInvoice) {
            $reference = 'ABOKER-PENDING-0001';
            $exists = Payment::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->where('invoice_id', $registrationInvoice->id)
                ->where('reference', $reference)
                ->exists();

            if (! $exists) {
                app(FinanceService::class)->recordPayment($registrationInvoice, [
                    'amount' => $registrationInvoice->amount,
                    'method' => 'bank_transfer',
                    'reference' => $reference,
                    'payer_phone' => $studentData['guardians'][$demoStudent->id]->phone,
                    'paid_at' => '2026-12-18 10:30:00',
                    'notes' => 'Local sample pending payment awaiting manual finance verification.',
                ], $studentData['student_user']);
            }
        }

        unset($financeUser);
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array<string, array{teacher: Teacher, user: User}>  $teacherData
     * @param  array<string, mixed>  $studentData
     */
    protected function seedLms(School $school, array $academic, array $teacherData, array $studentData, User $admin): void
    {
        $categorySpecs = [
            'STEM' => ['title' => 'STEM', 'description' => 'Science, technology, engineering and mathematics courses.', 'icon' => 'bi-calculator', 'position' => 1],
            'LANG' => ['title' => 'Languages', 'description' => 'Language and communication courses.', 'icon' => 'bi-translate', 'position' => 2],
        ];
        $categories = [];

        foreach ($categorySpecs as $code => $spec) {
            $category = LmsCategory::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'code' => $code,
            ]);
            $category->fill([
                'parent_id' => null,
                'title' => $spec['title'],
                'description' => $spec['description'],
                'icon' => $spec['icon'],
                'position' => $spec['position'],
                'status' => 'active',
            ])->save();
            $categories[$code] = $category;
        }

        $mathCourse = $this->ensureCourse($school, [
            'code' => 'MATH-G9-FREE',
            'title' => 'Mathematics Grade 9 Core',
            'category_id' => $categories['STEM']->id,
            'subject_id' => $academic['subjects']['MATH']->id,
            'grade_level_id' => $academic['grades'][9]->id,
            'instructor_id' => $teacherData['MATH']['teacher']->id,
            'description' => 'Core Grade 9 mathematics lessons covering number systems and linear equations.',
            'objectives' => "Identify rational and irrational numbers.\nSolve linear equations in one variable.\nApply mathematics to everyday problems.",
            'prerequisites' => 'Basic arithmetic operations and Grade 8 mathematics.',
            'is_free' => true,
            'price' => 0,
            'course_type' => 'compulsory',
            'duration_hours' => 24,
            'status' => 'published',
            'created_by' => $teacherData['MATH']['user']->id,
        ]);

        $physicsCourse = $this->ensureCourse($school, [
            'code' => 'PHY-G10-PAID',
            'title' => 'Physics Grade 10 Video Course',
            'category_id' => $categories['STEM']->id,
            'subject_id' => $academic['subjects']['PHY']->id,
            'grade_level_id' => $academic['grades'][10]->id,
            'instructor_id' => $teacherData['PHY']['teacher']->id,
            'description' => 'Supplementary video course on motion and forces. Requires a verified LMS access fee.',
            'objectives' => "Describe motion using distance, speed and velocity.\nExplain Newton's laws with examples.",
            'prerequisites' => 'Grade 9 mathematics.',
            'is_free' => false,
            'price' => 300,
            'course_type' => 'supplementary',
            'duration_hours' => 12,
            'status' => 'published',
            'created_by' => $teacherData['PHY']['user']->id,
        ]);

        $englishDraft = $this->ensureCourse($school, [
            'code' => 'ENG-G9-DRAFT',
            'title' => 'English Grade 9 Grammar Workshop',
            'category_id' => $categories['LANG']->id,
            'subject_id' => $academic['subjects']['ENG']->id,
            'grade_level_id' => $academic['grades'][9]->id,
            'instructor_id' => $teacherData['ENG']['teacher']->id,
            'description' => 'Draft workshop course used to demonstrate the LMS publishing workflow.',
            'objectives' => 'Review parts of speech and sentence structure.',
            'prerequisites' => null,
            'is_free' => true,
            'price' => 0,
            'course_type' => 'supplementary',
            'duration_hours' => 8,
            'status' => 'draft',
            'created_by' => $teacherData['ENG']['user']->id,
        ]);

        $moduleOne = $this->ensureModule($school, $mathCourse, 'Unit 1: Number Systems', 1);
        $moduleTwo = $this->ensureModule($school, $mathCourse, 'Unit 2: Linear Equations', 2);

        $lessons = [
            'number_intro' => $this->ensureLesson($school, $mathCourse, $moduleOne->id, [
                'title' => 'Introduction to Real Numbers',
                'content' => 'Real numbers include rational numbers and irrational numbers. Review how number sets relate to each other and how to place values on the number line.',
                'lesson_type' => 'text',
                'video_url' => null,
                'position' => 1,
                'duration_minutes' => 20,
                'is_published' => true,
            ]),
            'number_video' => $this->ensureLesson($school, $mathCourse, $moduleOne->id, [
                'title' => 'Video: Operations on Real Numbers',
                'content' => 'Watch the external video lesson, then list two examples of irrational numbers from daily life.',
                'lesson_type' => 'video',
                'video_url' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
                'position' => 2,
                'duration_minutes' => 15,
                'is_published' => true,
            ]),
            'equations_intro' => $this->ensureLesson($school, $mathCourse, $moduleTwo->id, [
                'title' => 'Linear Equations in One Variable',
                'content' => 'A linear equation in one variable can be written as ax + b = c where a is not zero. Solve by isolating the variable using inverse operations.',
                'lesson_type' => 'text',
                'video_url' => null,
                'position' => 3,
                'duration_minutes' => 25,
                'is_published' => true,
            ]),
            'equations_practice' => $this->ensureLesson($school, $mathCourse, $moduleTwo->id, [
                'title' => 'Practice: Solving Linear Equations',
                'content' => "Solve and check:\n1) 2x + 3 = 11\n2) 5x - 4 = 16\n3) 3(x - 2) = 12",
                'lesson_type' => 'text',
                'video_url' => null,
                'position' => 4,
                'duration_minutes' => 20,
                'is_published' => true,
            ]),
        ];

        $physicsModule = $this->ensureModule($school, $physicsCourse, 'Module 1: Motion in One Dimension', 1);
        $this->ensureLesson($school, $physicsCourse, $physicsModule->id, [
            'title' => 'Motion in One Dimension',
            'content' => 'Preview lesson: describe the difference between distance and displacement with an example.',
            'lesson_type' => 'text',
            'video_url' => null,
            'position' => 1,
            'duration_minutes' => 18,
            'is_published' => true,
        ]);

        $englishModule = $this->ensureModule($school, $englishDraft, 'Module 1: Parts of Speech', 1);
        $this->ensureLesson($school, $englishDraft, $englishModule->id, [
            'title' => 'Parts of Speech Overview',
            'content' => 'Identify nouns, verbs, adjectives and adverbs in short sentences.',
            'lesson_type' => 'text',
            'video_url' => null,
            'position' => 1,
            'duration_minutes' => 15,
            'is_published' => true,
        ]);

        $access = app(LmsAccessService::class);

        foreach ($studentData['by_grade'][9] as $student) {
            $access->enrol($student, $mathCourse, $admin->id);
        }

        $demoStudent = $studentData['demo_student'];
        $secondStudent = $studentData['second_student'];

        LessonProgress::withoutGlobalScopes()->updateOrCreate(
            ['lesson_id' => $lessons['number_intro']->id, 'student_id' => $demoStudent->id],
            [
                'school_id' => $school->id,
                'is_completed' => true,
                'last_position_seconds' => 0,
                'completed_at' => '2026-12-10 09:00:00',
            ],
        );

        $assignment = Assignment::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'course_id' => $mathCourse->id,
            'title' => 'Algebra Practice Set',
        ]);
        $assignment->fill([
            'description' => 'Solve the ten linear equation problems shared during the lesson. Show each step clearly.',
            'attachment_path' => null,
            'due_at' => '2027-01-15 23:59:00',
            'max_marks' => 20,
            'is_published' => true,
            'created_by' => $teacherData['MATH']['user']->id,
        ])->save();

        AssignmentSubmission::withoutGlobalScopes()->updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_id' => $demoStudent->id],
            [
                'school_id' => $school->id,
                'content' => 'I solved each equation by applying inverse operations and checked every answer by substitution.',
                'file_path' => null,
                'original_name' => null,
                'submitted_at' => '2026-12-18 14:20:00',
                'status' => 'submitted',
                'marks_obtained' => null,
                'feedback' => null,
                'graded_by' => null,
                'graded_at' => null,
            ],
        );

        AssignmentSubmission::withoutGlobalScopes()->updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_id' => $secondStudent->id],
            [
                'school_id' => $school->id,
                'content' => 'My solutions to all ten equations are attached in the notebook summary below.',
                'file_path' => null,
                'original_name' => null,
                'submitted_at' => '2026-12-18 15:05:00',
                'status' => 'graded',
                'marks_obtained' => 18,
                'feedback' => 'Clear working. Review the sign change in question 7.',
                'graded_by' => $teacherData['MATH']['user']->id,
                'graded_at' => '2026-12-19 10:00:00',
            ],
        );

        $quiz = Quiz::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'course_id' => $mathCourse->id,
            'title' => 'Number Systems Check',
        ]);
        $quiz->fill([
            'description' => 'Quick check on rational and irrational numbers.',
            'duration_minutes' => 15,
            'pass_mark_percent' => 50,
            'attempts_allowed' => 2,
            'is_published' => true,
            'available_from' => '2026-12-01 08:00:00',
            'available_until' => '2027-02-01 23:59:00',
            'created_by' => $teacherData['MATH']['user']->id,
        ])->save();

        $quizQuestions = [
            1 => [
                'question_type' => 'mcq',
                'question_text' => 'Which of the following is an irrational number?',
                'options' => ['0.5', 'Square root of 2', '3/4', '-7'],
                'correct_answer' => ['1'],
                'marks' => 1,
            ],
            2 => [
                'question_type' => 'true_false',
                'question_text' => 'Every integer is a rational number.',
                'options' => null,
                'correct_answer' => ['true'],
                'marks' => 1,
            ],
        ];
        $questions = [];

        foreach ($quizQuestions as $position => $spec) {
            $question = QuizQuestion::withoutGlobalScopes()->updateOrCreate(
                ['quiz_id' => $quiz->id, 'position' => $position],
                [
                    'question_type' => $spec['question_type'],
                    'question_text' => $spec['question_text'],
                    'options' => $spec['options'],
                    'correct_answer' => $spec['correct_answer'],
                    'marks' => $spec['marks'],
                ],
            );
            $questions[$position] = $question;
        }

        $attempt = QuizAttempt::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->where('quiz_id', $quiz->id)
            ->where('student_id', $demoStudent->id)
            ->whereIn('status', ['submitted', 'graded'])
            ->first();

        if (! $attempt) {
            $attempt = QuizAttempt::withoutGlobalScopes()->create([
                'school_id' => $school->id,
                'quiz_id' => $quiz->id,
                'student_id' => $demoStudent->id,
                'started_at' => '2026-12-19 09:00:00',
                'submitted_at' => '2026-12-19 09:12:00',
                'status' => 'graded',
                'score' => 2,
                'max_score' => 2,
            ]);
        }

        QuizAnswer::withoutGlobalScopes()->updateOrCreate(
            ['quiz_attempt_id' => $attempt->id, 'quiz_question_id' => $questions[1]->id],
            ['answer' => ['1'], 'is_correct' => true, 'marks_awarded' => 1],
        );
        QuizAnswer::withoutGlobalScopes()->updateOrCreate(
            ['quiz_attempt_id' => $attempt->id, 'quiz_question_id' => $questions[2]->id],
            ['answer' => ['true'], 'is_correct' => true, 'marks_awarded' => 1],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function ensureCourse(School $school, array $data): Course
    {
        $course = Course::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'code' => $data['code'],
        ]);
        $course->fill([
            ...$data,
            'school_id' => $school->id,
            'currency' => 'ETB',
        ]);

        if ($course->status !== 'published' && $course->status !== 'archived' && $course->published_at === null && ($data['status'] ?? null) === 'published') {
            $course->published_at = now();
        }

        $course->save();

        return $course;
    }

    protected function ensureModule(School $school, Course $course, string $title, int $position): CourseModule
    {
        $module = CourseModule::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => $title,
        ]);
        $module->fill(['position' => $position])->save();

        return $module;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function ensureLesson(School $school, Course $course, ?int $moduleId, array $data): Lesson
    {
        $lesson = Lesson::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'course_id' => $course->id,
            'title' => $data['title'],
        ]);
        $lesson->fill([
            ...$data,
            'course_module_id' => $moduleId,
            'file_path' => null,
        ])->save();

        return $lesson;
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array<string, array{teacher: Teacher, user: User}>  $teacherData
     * @param  array<string, mixed>  $studentData
     */
    protected function seedExams(School $school, array $academic, array $studentData, array $teacherData, User $admin): void
    {
        $year = $academic['year'];
        $term = $academic['terms']['term1'];
        $section = $academic['sections'][9];
        $mathTeacher = $teacherData['MATH'];

        $exam = Exam::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'section_id' => $section->id,
            'subject_id' => $academic['subjects']['MATH']->id,
            'title' => 'Grade 9 Mathematics Midterm Examination',
        ]);
        $exam->fill([
            'grade_level_id' => $academic['grades'][9]->id,
            'type' => 'midterm',
            'exam_date' => '2026-12-08',
            'max_marks' => 100,
            'pass_marks' => 50,
            'weight' => 40,
            'duration_minutes' => 90,
            'instructions' => 'Answer all questions. Show your working clearly and check each answer.',
            'status' => 'published',
            'created_by' => $mathTeacher['user']->id,
            'submitted_by' => $mathTeacher['user']->id,
            'submitted_at' => '2026-12-09 16:00:00',
            'approved_by' => $admin->id,
            'approved_at' => '2026-12-10 09:00:00',
            'published_at' => '2026-12-11 08:00:00',
            'locked_at' => null,
        ])->save();

        $marks = [82, 74, 65, 88, 57];
        $studentIndex = 0;

        foreach ($studentData['by_grade'][9] as $student) {
            ExamMark::withoutGlobalScopes()->updateOrCreate(
                ['exam_id' => $exam->id, 'student_id' => $student->id],
                [
                    'school_id' => $school->id,
                    'marks_obtained' => $marks[$studentIndex] ?? 60,
                    'is_absent' => false,
                    'remarks' => null,
                    'entered_by' => $mathTeacher['user']->id,
                    'updated_by' => $mathTeacher['user']->id,
                ],
            );
            $studentIndex++;
        }

        $approvals = [
            ['action' => 'submitted', 'user_id' => $mathTeacher['user']->id, 'remarks' => null],
            ['action' => 'approved', 'user_id' => $admin->id, 'remarks' => 'Results checked against the marking guide.'],
            ['action' => 'published', 'user_id' => $admin->id, 'remarks' => null],
        ];

        foreach ($approvals as $approval) {
            ResultApproval::withoutGlobalScopes()->updateOrCreate(
                [
                    'school_id' => $school->id,
                    'exam_id' => $exam->id,
                    'user_id' => $approval['user_id'],
                    'action' => $approval['action'],
                ],
                ['remarks' => $approval['remarks']],
            );
        }

        $questions = [
            1 => [
                'question_type' => 'mcq',
                'question_text' => 'Which of the following is an irrational number?',
                'marks' => 10,
                'correct_answer' => null,
                'topic' => 'Real numbers',
                'difficulty_level' => 'easy',
                'options' => [
                    ['label' => 'A', 'text' => '0.5', 'is_correct' => false],
                    ['label' => 'B', 'text' => 'Square root of 2', 'is_correct' => true],
                    ['label' => 'C', 'text' => '3/4', 'is_correct' => false],
                    ['label' => 'D', 'text' => '-7', 'is_correct' => false],
                ],
            ],
            2 => [
                'question_type' => 'true_false',
                'question_text' => 'Every integer is a rational number.',
                'marks' => 5,
                'correct_answer' => 'True',
                'topic' => 'Number systems',
                'difficulty_level' => 'easy',
                'options' => [
                    ['label' => 'A', 'text' => 'True', 'is_correct' => true],
                    ['label' => 'B', 'text' => 'False', 'is_correct' => false],
                ],
            ],
            3 => [
                'question_type' => 'short_answer',
                'question_text' => 'Solve: 3x - 7 = 11. State the value of x.',
                'marks' => 5,
                'correct_answer' => '6',
                'topic' => 'Linear equations',
                'difficulty_level' => 'medium',
                'options' => [],
            ],
        ];
        $savedQuestions = [];

        foreach ($questions as $questionNo => $spec) {
            $question = ExamQuestion::withoutGlobalScopes()->updateOrCreate(
                ['exam_id' => $exam->id, 'question_no' => $questionNo],
                [
                    'school_id' => $school->id,
                    'question_type' => $spec['question_type'],
                    'question_text' => $spec['question_text'],
                    'marks' => $spec['marks'],
                    'correct_answer' => $spec['correct_answer'],
                    'topic' => $spec['topic'],
                    'difficulty_level' => $spec['difficulty_level'],
                ],
            );
            $savedQuestions[$questionNo] = $question;

            foreach ($spec['options'] as $option) {
                QuestionOption::withoutGlobalScopes()->updateOrCreate(
                    ['exam_question_id' => $question->id, 'label' => $option['label']],
                    [
                        'option_text' => $option['text'],
                        'is_correct' => $option['is_correct'],
                    ],
                );
            }
        }

        $demoStudent = $studentData['demo_student'];
        $secondStudent = $studentData['second_student'];
        $mcqOptions = QuestionOption::withoutGlobalScopes()
            ->where('exam_question_id', $savedQuestions[1]->id)
            ->get()
            ->keyBy('label');
        $trueFalseOptions = QuestionOption::withoutGlobalScopes()
            ->where('exam_question_id', $savedQuestions[2]->id)
            ->get()
            ->keyBy('label');

        $responses = [
            [$demoStudent, $savedQuestions[1], $mcqOptions['B'] ?? null, null, true, 10],
            [$demoStudent, $savedQuestions[2], $trueFalseOptions['A'] ?? null, null, true, 5],
            [$demoStudent, $savedQuestions[3], null, 'x = 6', true, 5],
            [$secondStudent, $savedQuestions[1], $mcqOptions['B'] ?? null, null, true, 10],
            [$secondStudent, $savedQuestions[2], $trueFalseOptions['B'] ?? null, null, false, 0],
            [$secondStudent, $savedQuestions[3], null, 'x = 8', false, 0],
        ];

        foreach ($responses as [$student, $question, $option, $responseText, $isCorrect, $marksAwarded]) {
            StudentResponse::withoutGlobalScopes()->updateOrCreate(
                ['exam_question_id' => $question->id, 'student_id' => $student->id],
                [
                    'exam_id' => $exam->id,
                    'selected_option_id' => $option?->id,
                    'response_text' => $responseText,
                    'is_correct' => $isCorrect,
                    'marks_awarded' => $marksAwarded,
                ],
            );
        }

        $draftExam = Exam::withoutGlobalScopes()->firstOrNew([
            'school_id' => $school->id,
            'academic_year_id' => $year->id,
            'academic_term_id' => $term->id,
            'section_id' => $academic['sections'][10]->id,
            'subject_id' => $academic['subjects']['PHY']->id,
            'title' => 'Grade 10 Physics Class Test',
        ]);
        $draftExam->fill([
            'grade_level_id' => $academic['grades'][10]->id,
            'type' => 'class_test',
            'exam_date' => '2027-01-12',
            'max_marks' => 20,
            'pass_marks' => 10,
            'weight' => 10,
            'duration_minutes' => 40,
            'instructions' => 'Answer all questions in the exercise book. Calculators are allowed.',
            'status' => 'draft',
            'created_by' => $teacherData['PHY']['user']->id,
            'submitted_by' => null,
            'submitted_at' => null,
            'approved_by' => null,
            'approved_at' => null,
            'published_at' => null,
            'locked_at' => null,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array<string, array{teacher: Teacher, user: User}>  $teacherData
     * @param  array<string, mixed>  $studentData
     */
    protected function seedAttendance(School $school, array $academic, array $studentData, array $teacherData): void
    {
        $section = $academic['sections'][9];
        $subject = $academic['subjects']['MATH'];
        $teacher = $teacherData['MATH'];
        $students = $studentData['by_grade'][9];

        $sessions = [
            [
                'date' => '2026-12-14',
                'label' => 'Period 1',
                'statuses' => ['present', 'present', 'present', 'late', 'present'],
                'remarks' => [3 => 'Arrived 10 minutes late'],
            ],
            [
                'date' => '2026-12-16',
                'label' => 'Period 2',
                'statuses' => ['present', 'absent', 'present', 'present', 'present'],
                'remarks' => [1 => 'Guardian reported illness'],
            ],
        ];

        foreach ($sessions as $spec) {
            $session = AttendanceSession::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->where('section_id', $section->id)
                ->where('subject_id', $subject->id)
                ->whereDate('date', $spec['date'])
                ->where('session_label', $spec['label'])
                ->first();

            if (! $session) {
                $session = new AttendanceSession([
                    'school_id' => $school->id,
                    'section_id' => $section->id,
                    'subject_id' => $subject->id,
                    'date' => $spec['date'],
                    'session_label' => $spec['label'],
                ]);
            }

            $session->fill([
                'academic_year_id' => $academic['year']->id,
                'academic_term_id' => $academic['terms']['term1']->id,
                'grade_level_id' => $academic['grades'][9]->id,
                'teacher_id' => $teacher['teacher']->id,
                'status' => 'submitted',
                'submitted_by' => $teacher['user']->id,
                'submitted_at' => $spec['date'].' 08:05:00',
                'locked_by' => null,
                'locked_at' => null,
            ])->save();

            foreach ($students as $index => $student) {
                AttendanceRecord::withoutGlobalScopes()->updateOrCreate(
                    ['attendance_session_id' => $session->id, 'student_id' => $student->id],
                    [
                        'school_id' => $school->id,
                        'status' => $spec['statuses'][$index] ?? 'present',
                        'remarks' => $spec['remarks'][$index] ?? null,
                        'recorded_by' => $teacher['user']->id,
                    ],
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $academic
     * @param  array<string, array{teacher: Teacher, user: User}>  $teacherData
     */
    protected function seedTimetable(School $school, array $academic, array $teacherData): void
    {
        $subjectOrder = ['MATH', 'ENG', 'PHY', 'CHE', 'BIO', 'HIS', 'GEO', 'AMH'];
        $gradeLevels = array_keys($academic['sections']);
        $starts = ['08:00', '08:45', '09:30', '10:15', '11:00', '11:45'];
        $ends = ['08:40', '09:25', '10:10', '10:55', '11:40', '12:25'];

        foreach ($gradeLevels as $gradeIndex => $level) {
            $section = $academic['sections'][$level];

            for ($day = 1; $day <= 5; $day++) {
                $code = $subjectOrder[($gradeIndex + $day) % count($subjectOrder)];

                $timetableSession = TimetableSession::withoutGlobalScopes()->firstOrNew([
                    'school_id' => $school->id,
                    'academic_year_id' => $academic['year']->id,
                    'section_id' => $section->id,
                    'subject_id' => $academic['subjects'][$code]->id,
                    'day_of_week' => $day,
                ]);
                $timetableSession->fill([
                    'teacher_id' => $teacherData[$code]['teacher']->id,
                    'classroom_id' => $academic['classrooms'][$level]->id,
                    'start_time' => $starts[$gradeIndex].':00',
                    'end_time' => $ends[$gradeIndex].':00',
                ])->save();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $studentData
     */
    protected function seedLibrary(School $school, array $studentData, User $librarian): void
    {
        $titleSpecs = [
            [
                'title' => 'Mathematics for Ethiopian Secondary Schools Grade 9',
                'author' => 'Ministry of Education',
                'publisher' => 'Ethiopian Education and Training Authority',
                'isbn' => '978-99944-2-101-1',
                'category' => 'Textbook',
                'description' => 'Grade 9 mathematics textbook covering number systems, algebra and geometry.',
                'loan_days' => 14,
                'max_renews' => 2,
                'fine_per_day' => 5,
                'replacement_fee' => 250,
                'accrue_fines_daily' => true,
                'shelf' => 'A-01',
                'copies' => 3,
            ],
            [
                'title' => 'Physics Grade 10 Student Textbook',
                'author' => 'Ministry of Education',
                'publisher' => 'Ethiopian Education and Training Authority',
                'isbn' => '978-99944-2-102-8',
                'category' => 'Textbook',
                'description' => 'Grade 10 physics textbook with mechanics, electricity and waves units.',
                'loan_days' => 14,
                'max_renews' => 1,
                'fine_per_day' => 5,
                'replacement_fee' => 220,
                'accrue_fines_daily' => false,
                'shelf' => 'B-02',
                'copies' => 2,
            ],
            [
                'title' => 'English Grammar in Use',
                'author' => 'Raymond Murphy',
                'publisher' => 'Cambridge University Press',
                'isbn' => '978-1-108-45765-1',
                'category' => 'Reference',
                'description' => 'Self-study reference and practice book for intermediate English learners.',
                'loan_days' => 7,
                'max_renews' => 1,
                'fine_per_day' => 3,
                'replacement_fee' => 450,
                'accrue_fines_daily' => false,
                'shelf' => 'C-03',
                'copies' => 2,
            ],
        ];

        $copiesByTitle = [];
        $copySequence = 0;

        foreach ($titleSpecs as $spec) {
            $title = LibraryTitle::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'title' => $spec['title'],
            ]);
            $title->fill([
                'author' => $spec['author'],
                'publisher' => $spec['publisher'],
                'isbn' => $spec['isbn'],
                'category' => $spec['category'],
                'description' => $spec['description'],
                'loan_days' => $spec['loan_days'],
                'max_renews' => $spec['max_renews'],
                'fine_per_day' => $spec['fine_per_day'],
                'replacement_fee' => $spec['replacement_fee'],
                'accrue_fines_daily' => $spec['accrue_fines_daily'],
            ])->save();

            $copiesByTitle[$spec['title']] = [];

            for ($copyIndex = 1; $copyIndex <= $spec['copies']; $copyIndex++) {
                $copySequence++;
                $barcode = sprintf('LIB-ABOKER-%05d', $copySequence);
                $copy = LibraryCopy::withoutGlobalScopes()->firstOrNew([
                    'school_id' => $school->id,
                    'barcode' => $barcode,
                ]);

                if (! $copy->exists) {
                    $copy->fill([
                        'library_title_id' => $title->id,
                        'status' => LibraryCopy::STATUS_AVAILABLE,
                        'shelf_location' => $spec['shelf'],
                    ])->save();
                } elseif ((int) $copy->library_title_id !== (int) $title->id) {
                    $copy->update(['library_title_id' => $title->id]);
                }

                $copiesByTitle[$spec['title']][] = $copy;
            }
        }

        $mathCopies = $copiesByTitle['Mathematics for Ethiopian Secondary Schools Grade 9'];
        $secondStudent = $studentData['second_student'];
        $demoStudent = $studentData['demo_student'];

        if (isset($mathCopies[2])) {
            $activeCopy = $mathCopies[2];
            $activeLoan = LibraryLoan::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->where('library_copy_id', $activeCopy->id)
                ->where('status', LibraryLoan::STATUS_BORROWED)
                ->first();

            if (! $activeLoan) {
                $activeCopy->refresh();

                if ($activeCopy->status === LibraryCopy::STATUS_AVAILABLE) {
                    app(LibraryService::class)->issue(
                        $secondStudent,
                        $activeCopy,
                        $librarian,
                        'Sample active library loan for module testing.',
                    );
                }
            }
        }

        if (isset($mathCopies[1])) {
            $returnedCopy = $mathCopies[1];
            $returnedLoan = LibraryLoan::withoutGlobalScopes()
                ->where('school_id', $school->id)
                ->where('library_copy_id', $returnedCopy->id)
                ->where('student_id', $demoStudent->id)
                ->where('status', LibraryLoan::STATUS_RETURNED)
                ->first();

            if (! $returnedLoan) {
                LibraryLoan::withoutGlobalScopes()->create([
                    'school_id' => $school->id,
                    'library_copy_id' => $returnedCopy->id,
                    'student_id' => $demoStudent->id,
                    'issued_by' => $librarian->id,
                    'returned_by' => $librarian->id,
                    'borrowed_at' => '2026-11-10 09:00:00',
                    'due_date' => '2026-11-24',
                    'returned_at' => '2026-11-21 15:30:00',
                    'status' => LibraryLoan::STATUS_RETURNED,
                    'fine_amount' => 0,
                    'notes' => 'Sample returned loan for borrowing history.',
                ]);
            }
        }
    }

    protected function seedAnnouncements(School $school, User $admin): void
    {
        $specs = [
            [
                'title' => 'Welcome to the 2026/2027 Academic Year',
                'body' => 'Term 1 begins on 7 September 2026. Students should bring their textbooks and stationery from the first day of classes.',
                'audience' => 'all',
                'publish_at' => '2026-09-07 08:00:00',
                'expires_at' => '2027-01-15 23:59:00',
                'is_published' => true,
            ],
            [
                'title' => 'Grade 9 Mathematics Midterm Results Published',
                'body' => 'Grade 9 midterm mathematics results are now available in the student portal. Families may contact the class teacher for feedback.',
                'audience' => 'students',
                'publish_at' => '2026-12-11 08:30:00',
                'expires_at' => '2027-01-31 23:59:00',
                'is_published' => true,
            ],
            [
                'title' => 'Parent-Teacher Meeting (Draft)',
                'body' => 'A parent-teacher meeting is planned for January 2027. Venue and schedule details will be confirmed before publication.',
                'audience' => 'parents',
                'publish_at' => '2027-01-10 09:00:00',
                'expires_at' => '2027-01-12 23:59:00',
                'is_published' => false,
            ],
        ];

        foreach ($specs as $spec) {
            $announcement = Announcement::withoutGlobalScopes()->firstOrNew([
                'school_id' => $school->id,
                'title' => $spec['title'],
            ]);
            $announcement->fill([
                'body' => $spec['body'],
                'audience' => $spec['audience'],
                'publish_at' => $spec['publish_at'],
                'expires_at' => $spec['expires_at'],
                'is_published' => $spec['is_published'],
                'created_by' => $admin->id,
            ])->save();
        }
    }
}
