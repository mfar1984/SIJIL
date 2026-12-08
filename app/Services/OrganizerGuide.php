<?php

namespace App\Services;

use App\Models\User;
use App\Support\AccountScope;
use App\Support\CertificateQuota;
use App\Support\SubAdminPool;
use Carbon\CarbonInterface;
use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * The personal Organizer guide: two pages made for one account (sign-in
 * details, who manages it, its certificate quota and validity, first steps,
 * whom to contact) placed after the "Maklumat Dokumen" page of the Organizer
 * manual, followed by the whole manual unchanged.
 *
 * Two pages, so a double-sided print keeps the manual's own left and right
 * pages. The manual's printed page numbers are untouched, so every chapter
 * reference in it still holds.
 *
 * The password is printed only when the caller has it (just after it was set);
 * the database only keeps a hash.
 */
class OrganizerGuide
{
    /** The manual shipped with the app; a newer copy in storage wins. */
    public const MANUAL = 'manuals/buku-panduan-penganjur.pdf';

    /** Pages of the manual that come before the personal pages. */
    private const INSERT_AFTER = 2;

    /**
     * Printed page numbers in resources/manuals/buku-panduan-penganjur.pdf that the
     * personal pages point to. Check them whenever the manual is rebuilt.
     */
    private const PAGE = [
        'map' => 7,        // Bab 2 Peta Pantas
        'login' => 8,      // Bab 3 Log Masuk Kali Pertama
        'delivery' => 13,  // Bab 4 Tetapan E-mel dan SMS
        'quota' => 47,     // 9.6 Kuota sijil
        'contacts' => 68,  // Lampiran D Maklumat Hubungan
        'sub_admin' => 70, // Lampiran F Sub Admin
    ];

    private const NAVY = [21, 58, 96];

    private const GOLD = [183, 121, 31];

    private const GREY = [107, 118, 130];

    private const LINE = [212, 219, 227];

    private const SOFT = [243, 246, 249];

    private const RED = [192, 38, 45];

    private const MONTHS = [1 => 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];

    private Fpdi $pdf;

    private User $user;

    private ?User $manager;

    private ?string $password;

    private ?User $actor;

    private string $font = 'dejavusans';

    public static function manualPath(): ?string
    {
        foreach ([storage_path('app/'.self::MANUAL), resource_path(self::MANUAL)] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return string The PDF bytes.
     */
    public static function build(User $user, ?string $password = null, ?User $actor = null): string
    {
        return (new self($user, $password, $actor))->render();
    }

    private function __construct(User $user, ?string $password, ?User $actor)
    {
        $this->user = $user;
        $this->password = $password;
        $this->actor = $actor;
        $this->manager = AccountScope::parentOf($user);
    }

    private function render(): string
    {
        $pdf = new Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(18, 18, 18);
        $pdf->setFontSubsetting(true);
        $pdf->SetCreator('e-Certificate');
        $pdf->SetAuthor('e-Certificate');
        $pdf->SetTitle('Buku Panduan Penganjur - '.$this->user->name);
        $pdf->SetSubject('Buku panduan dan maklumat akaun penganjur');
        $this->pdf = $pdf;

        $manual = static::manualPath();
        $pages = 0;

        if ($manual) {
            $pages = $pdf->setSourceFile($manual);

            for ($i = 1; $i <= min(self::INSERT_AFTER, $pages); $i++) {
                $this->importPage($i);
            }
        }

        $this->accountPage();
        $this->supportPage();

        for ($i = self::INSERT_AFTER + 1; $i <= $pages; $i++) {
            $this->importPage($i);
        }

        return $pdf->Output('', 'S');
    }

    private function importPage(int $number): void
    {
        $template = $this->pdf->importPage($number);
        $size = $this->pdf->getTemplateSize($template);
        $this->pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
        $this->pdf->useTemplate($template);
    }

    // ------------------------------------------------------------------ pages

    private function accountPage(): void
    {
        $pdf = $this->pdf;
        $this->newPage('i');
        $y = 27;

        $y = $this->title($y, 'Maklumat Akaun Anda', 'Halaman ini disediakan khas untuk '.$this->user->name.' pada '.$this->date(now()).'. Simpan dokumen ini di tempat selamat.');

        $y = $this->sectionBar($y + 2, 'Butiran log masuk');
        $y = $this->rows($y, [
            ['Alamat portal', $this->portalUrl()],
            ['Nama pengguna (e-mel)', (string) $this->user->email],
            ['Kata laluan sementara', $this->password ?? ''],
            ['Peranan', $this->roleLabel()],
        ], passwordRow: 2);

        $y = $this->sectionBar($y + 4, 'Butiran akaun');
        $rows = [
            ['Nama penganjur', (string) $this->user->name],
            ['Organisasi', (string) ($this->user->org_name ?: $this->user->organization ?: '-')],
            ['No. telefon', (string) ($this->user->phone ?: '-')],
            ['Diurus oleh', $this->managerLabel()],
            ['Tempoh sah akaun', $this->validityLabel()],
            ['Kuota sijil', $this->quotaLabel()],
        ];
        $y = $this->rows($y, $rows);

        $y = $this->box($y + 5, $this->password !== null ? 'Perhatian: dokumen ini mengandungi kata laluan' : 'Perhatian: kata laluan tidak disertakan', $this->password !== null
            ? 'Jangan kongsi atau tinggalkan dokumen ini di tempat terbuka. Pada log masuk pertama, sistem akan meminta anda menetapkan kata laluan baharu di halaman Profile. Selepas itu, kata laluan sementara di atas tidak lagi boleh digunakan.'
            : 'Salinan ini tidak memaparkan kata laluan kerana sistem tidak menyimpan kata laluan dalam bentuk yang boleh dibaca. Minta '.$this->contactName().' menetapkan kata laluan sementara yang baharu, atau klik Forgot your password? di halaman log masuk.', self::GOLD);

        $y = $this->heading($y + 5, 'Langkah pertama');
        $steps = [
            'Buka '.$this->portalUrl().' dalam pelayar komputer, kemudian klik Log In (Bab 3, m/s '.self::PAGE['login'].').',
            'Masukkan nama pengguna dan kata laluan sementara seperti dalam jadual di atas.',
            'Tetapkan kata laluan baharu yang hanya anda tahu apabila diminta, kemudian lengkapkan profil dan maklumat organisasi (Bab 3).',
            'Sediakan tetapan e-mel supaya sijil boleh dihantar kepada peserta (Bab 4, m/s '.self::PAGE['delivery'].').',
            'Ikut Peta Pantas (Bab 2, m/s '.self::PAGE['map'].') untuk mencipta acara pertama anda, dari templat sijil hingga sijil dihantar.',
        ];
        $y = $this->steps($y, $steps);

        $y = $this->heading($y + 3, 'Siapa yang perlu dihubungi');
        $contact = $this->contactName();
        $y = $this->table($y, ['Perkara', 'Hubungi'], [
            ['Terlupa kata laluan, akaun disekat atau perlu ditukar maklumat', $contact],
            ['Menambah kuota sijil atau melanjutkan tempoh akaun', $contact],
            ['Masalah teknikal sistem atau pertanyaan cara penggunaan', 'Helpdesk dalam sistem (Bab 10) atau Lampiran D, m/s '.self::PAGE['contacts']],
        ], [95, 79]);

        $this->footer('i');
    }

    private function supportPage(): void
    {
        $this->newPage('ii');
        $y = 27;

        $y = $this->title($y, 'Akaun, Kuota dan Sokongan', 'Ringkasan perkara yang khusus untuk akaun anda. Cara penggunaan sistem diterangkan dalam bab-bab buku ini.');

        $y = $this->heading($y + 2, 'Kuota sijil anda');
        $y = $this->paragraph($y, $this->quotaExplanation());

        $y = $this->heading($y + 4, 'Senarai semak permulaan');
        $checklist = [
            ['Log masuk dan tetapkan kata laluan baharu', 'Bab 3'],
            ['Lengkapkan profil dan maklumat organisasi', 'Bab 3'],
            ['Tetapkan e-mel penghantaran (Config Delivery) dan hantar e-mel ujian', 'Bab 4'],
            ['Reka templat sijil dan semak dengan Preview', 'Bab 5'],
            ['Cipta acara pertama dan salin pautan pendaftaran', 'Bab 6'],
            ['Daftarkan peserta (borang, import atau manual)', 'Bab 7'],
            ['Sediakan sesi kehadiran jika perlu', 'Bab 8'],
            ['Jana dan hantar sijil, kemudian semak kuota', 'Bab 9'],
        ];
        $y = $this->checklist($y, $checklist);

        $y = $this->heading($y + 5, 'Amalan baik keselamatan akaun');
        $y = $this->bullets($y, [
            'Satu akaun untuk satu penganjur. Jangan berkongsi nama pengguna dan kata laluan dengan orang lain.',
            'Log keluar (Log Out) selepas menggunakan komputer yang dikongsi atau komputer awam.',
            'Tukar kata laluan di halaman Profile dengan segera jika anda mengesyaki ia telah diketahui orang lain.',
            'Musnahkan atau simpan dengan selamat cetakan dokumen ini selepas anda menetapkan kata laluan sendiri.',
        ]);

        $y = $this->heading($y + 4, 'Nota');
        $this->noteLines($y, 272);

        $this->footer('ii');
    }

    // ----------------------------------------------------------------- pieces

    private function newPage(string $label): void
    {
        $pdf = $this->pdf;
        $pdf->AddPage('P', 'A4');

        // Header, matching the manual's running head.
        $pdf->SetFont($this->font, 'B', 8.5);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->SetXY(18, 10);
        $pdf->Cell(120, 4, 'Buku Panduan Sistem e-Certificate', 0, 0, 'L');
        $pdf->SetFont($this->font, '', 6.5);
        $pdf->SetTextColor(...self::GREY);
        $pdf->SetXY(18, 14);
        $pdf->Cell(120, 3, 'Maklumat akaun peribadi', 0, 0, 'L');

        $pdf->SetFillColor(...self::GOLD);
        $pdf->Rect(170.2, 11.2, 0.7, 4, 'F');
        $pdf->SetFont($this->font, 'B', 6.5);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->setFontSpacing(0.35);
        $pdf->SetXY(172, 11.6);
        $pdf->Cell(20, 3.2, 'PENGANJUR', 0, 0, 'L');
        $pdf->setFontSpacing(0);

        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(0.25);
        $pdf->Line(18, 19.5, 192, 19.5);
    }

    private function footer(string $label): void
    {
        $pdf = $this->pdf;
        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(0.25);
        $pdf->Line(18, 282, 192, 282);

        $pdf->SetFont($this->font, '', 7);
        $pdf->SetTextColor(...self::GREY);
        $pdf->SetXY(18, 284);
        $pdf->Cell(120, 4, 'Disediakan khas untuk '.$this->user->name.'  ·  SULIT', 0, 0, 'L');

        $pdf->SetFont($this->font, 'B', 7);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->SetXY(132, 284);
        $pdf->Cell(52, 4, 'Halaman peribadi', 0, 0, 'R');
        $pdf->SetTextColor(...self::GOLD);
        $pdf->Cell(4, 4, '|', 0, 0, 'C');
        $pdf->SetTextColor(...self::NAVY);
        $pdf->Cell(4, 4, $label, 0, 0, 'L');
    }

    private function title(float $y, string $title, string $subtitle): float
    {
        $pdf = $this->pdf;

        // Badge like the manual's chapter openers.
        $pdf->SetFillColor(...self::NAVY);
        $pdf->RoundedRect(18, $y, 22, 15, 1.5, '1111', 'F');
        $pdf->SetFont($this->font, 'B', 5.5);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->setFontSpacing(0.3);
        $pdf->SetXY(18, $y + 2);
        $pdf->Cell(22, 3, 'AKAUN', 0, 0, 'C');
        $pdf->setFontSpacing(0);
        // A small person icon.
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Circle(29, $y + 8.1, 1.9, 0, 360, 'F');
        $pdf->RoundedRect(25.3, $y + 10.5, 7.4, 3.0, 1.4, '1001', 'F');

        $pdf->SetFont($this->font, 'B', 17);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->SetXY(44, $y - 0.5);
        $pdf->Cell(148, 9, $title, 0, 0, 'L');

        $pdf->SetFont($this->font, '', 8.5);
        $pdf->SetTextColor(...self::GREY);
        $pdf->SetXY(44, $y + 8.5);
        $pdf->MultiCell(148, 4, $subtitle, 0, 'L');

        return max($y + 17, $pdf->GetY()) + 3;
    }

    private function sectionBar(float $y, string $text): float
    {
        $pdf = $this->pdf;
        $pdf->SetFillColor(...self::NAVY);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont($this->font, 'B', 8.5);
        $pdf->SetXY(18, $y);
        $pdf->Cell(174, 7, '  '.$text, 0, 0, 'L', true);

        return $y + 7;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $rows
     */
    private function rows(float $y, array $rows, ?int $passwordRow = null): float
    {
        $pdf = $this->pdf;
        $labelWidth = 52;
        $valueWidth = 174 - $labelWidth;

        foreach ($rows as $i => [$label, $value]) {
            $isPassword = $passwordRow === $i;
            $missing = $isPassword && $value === '';

            $pdf->SetFont($this->font, '', 8.5);
            $text = $missing ? 'Tidak disertakan dalam salinan ini (lihat Perhatian di bawah).' : $value;
            $font = $isPassword && ! $missing ? ['courier', 'B', 12] : [$this->font, $missing ? 'I' : '', 8.5];
            $pdf->SetFont(...$font);
            $height = max(7.5, $pdf->getStringHeight($valueWidth - 4, $text) + 3.5);

            $pdf->SetFillColor(...($i % 2 === 0 ? self::SOFT : [255, 255, 255]));
            $pdf->Rect(18, $y, 174, $height, 'F');
            $pdf->SetDrawColor(...self::LINE);
            $pdf->Line(18, $y + $height, 192, $y + $height);

            $pdf->SetFont($this->font, 'B', 8.5);
            $pdf->SetTextColor(...self::NAVY);
            $pdf->SetXY(20, $y + 1.75);
            $pdf->MultiCell($labelWidth - 4, 4, $label, 0, 'L');

            $pdf->SetFont(...$font);
            $pdf->SetTextColor(...($missing ? self::GREY : ($isPassword ? self::RED : [33, 37, 41])));
            $pdf->SetXY(18 + $labelWidth, $y + ($isPassword && ! $missing ? 1.5 : 1.75));
            $pdf->MultiCell($valueWidth - 4, 4, $text, 0, 'L');

            $y += $height;
        }

        return $y;
    }

    private function heading(float $y, string $text): float
    {
        $pdf = $this->pdf;
        $pdf->SetFont($this->font, 'B', 10.5);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->SetXY(18, $y);
        $pdf->Cell(174, 6, $text, 0, 0, 'L');

        return $y + 7;
    }

    private function paragraph(float $y, string $text): float
    {
        $pdf = $this->pdf;
        $pdf->SetFont($this->font, '', 8.5);
        $pdf->SetTextColor(33, 37, 41);
        $pdf->setCellHeightRatio(1.45);
        $pdf->SetXY(18, $y);
        $pdf->MultiCell(174, 4, $text, 0, 'L');
        $pdf->setCellHeightRatio(1.25);

        return $pdf->GetY();
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $colour
     */
    private function box(float $y, string $title, string $text, array $colour): float
    {
        $pdf = $this->pdf;
        $pdf->SetFont($this->font, '', 8.3);
        $height = $pdf->getStringHeight(164, $text) + 11;

        $pdf->SetFillColor(253, 248, 236);
        $pdf->SetDrawColor(...$colour);
        $pdf->SetLineWidth(0.3);
        $pdf->RoundedRect(18, $y, 174, $height, 1.5, '1111', 'DF');
        $pdf->SetFillColor(...$colour);
        $pdf->Rect(18, $y, 1.4, $height, 'F');

        $pdf->SetFont($this->font, 'B', 8.5);
        $pdf->SetTextColor(...$colour);
        $pdf->SetXY(23, $y + 2.5);
        $pdf->Cell(164, 4, $title, 0, 0, 'L');

        $pdf->SetFont($this->font, '', 8.3);
        $pdf->SetTextColor(55, 60, 66);
        $pdf->SetXY(23, $y + 7.5);
        $pdf->MultiCell(164, 4, $text, 0, 'L');

        return $y + $height;
    }

    /**
     * @param  list<string>  $steps
     */
    private function steps(float $y, array $steps): float
    {
        $pdf = $this->pdf;

        foreach ($steps as $i => $text) {
            $pdf->SetFillColor(...self::RED);
            $pdf->Circle(21.2, $y + 2.6, 2.6, 0, 360, 'F');
            $pdf->SetFont($this->font, 'B', 7.5);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetXY(18.6, $y + 0.6);
            $pdf->Cell(5.2, 4, (string) ($i + 1), 0, 0, 'C');

            $pdf->SetFont($this->font, '', 8.5);
            $pdf->SetTextColor(33, 37, 41);
            $pdf->SetXY(27, $y + 0.4);
            $pdf->MultiCell(165, 4, $text, 0, 'L');
            $y = max($pdf->GetY(), $y + 5.2) + 2.2;
        }

        return $y;
    }

    /**
     * @param  list<string>  $head
     * @param  list<array{0: string, 1: string}>  $rows
     * @param  array{0: float, 1: float}  $widths
     */
    private function table(float $y, array $head, array $rows, array $widths): float
    {
        $pdf = $this->pdf;
        $pdf->SetFillColor(...self::NAVY);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont($this->font, 'B', 8.3);
        $pdf->SetXY(18, $y);
        $pdf->Cell($widths[0], 7, '  '.$head[0], 0, 0, 'L', true);
        $pdf->Cell($widths[1], 7, '  '.$head[1], 0, 0, 'L', true);
        $y += 7;

        foreach ($rows as $i => [$a, $b]) {
            $pdf->SetFont($this->font, '', 8.3);
            $height = max($pdf->getStringHeight($widths[0] - 4, $a), $pdf->getStringHeight($widths[1] - 4, $b)) + 3.5;

            $pdf->SetFillColor(...($i % 2 === 0 ? self::SOFT : [255, 255, 255]));
            $pdf->Rect(18, $y, 174, $height, 'F');
            $pdf->SetDrawColor(...self::LINE);
            $pdf->Line(18, $y + $height, 192, $y + $height);

            $pdf->SetTextColor(33, 37, 41);
            $pdf->SetXY(20, $y + 1.75);
            $pdf->MultiCell($widths[0] - 4, 4, $a, 0, 'L');
            $pdf->SetFont($this->font, 'B', 8.3);
            $pdf->SetTextColor(...self::NAVY);
            $pdf->SetXY(18 + $widths[0] + 2, $y + 1.75);
            $pdf->MultiCell($widths[1] - 4, 4, $b, 0, 'L');

            $y += $height;
        }

        return $y;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $items
     */
    private function checklist(float $y, array $items): float
    {
        $pdf = $this->pdf;

        foreach ($items as $i => [$text, $ref]) {
            $pdf->SetFillColor(...($i % 2 === 0 ? self::SOFT : [255, 255, 255]));
            $pdf->Rect(18, $y, 174, 7.2, 'F');

            $pdf->SetDrawColor(...self::NAVY);
            $pdf->SetLineWidth(0.3);
            $pdf->Rect(21, $y + 1.7, 3.8, 3.8, 'D');

            $pdf->SetFont($this->font, '', 8.5);
            $pdf->SetTextColor(33, 37, 41);
            $pdf->SetXY(28, $y + 1.6);
            $pdf->Cell(140, 4, $text, 0, 0, 'L');

            $pdf->SetFont($this->font, '', 7.5);
            $pdf->SetTextColor(...self::GREY);
            $pdf->SetXY(168, $y + 1.6);
            $pdf->Cell(22, 4, $ref, 0, 0, 'R');

            $y += 7.2;
        }

        return $y;
    }

    /**
     * @param  list<string>  $items
     */
    private function bullets(float $y, array $items): float
    {
        $pdf = $this->pdf;

        foreach ($items as $text) {
            $pdf->SetFillColor(...self::GOLD);
            $pdf->Circle(21.5, $y + 2.2, 0.9, 0, 360, 'F');
            $pdf->SetFont($this->font, '', 8.5);
            $pdf->SetTextColor(33, 37, 41);
            $pdf->SetXY(25, $y + 0.2);
            $pdf->MultiCell(167, 4, $text, 0, 'L');
            $y = $pdf->GetY() + 1.6;
        }

        return $y;
    }

    private function noteLines(float $y, float $bottom): void
    {
        $pdf = $this->pdf;
        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(0.25);

        for ($line = $y + 7; $line <= $bottom; $line += 8) {
            $pdf->Line(18, $line, 192, $line);
        }
    }

    // ------------------------------------------------------------------ words

    private function portalUrl(): string
    {
        return rtrim((string) config('app.url'), '/') ?: url('/');
    }

    private function roleLabel(): string
    {
        if (AccountScope::isSubAdmin($this->user)) {
            return 'Sub Admin (pentadbir kecil yang menguruskan akaun penganjur)';
        }

        return 'Organizer (penganjur)';
    }

    private function managerLabel(): string
    {
        if (! $this->manager) {
            return 'Pentadbir Sistem e-Certificate';
        }

        $parts = array_filter([
            $this->manager->name,
            $this->manager->org_name ?: $this->manager->organization,
            $this->manager->email,
            $this->manager->phone,
        ]);

        return implode(', ', $parts);
    }

    private function contactName(): string
    {
        return $this->manager
            ? $this->manager->name.' (Sub Admin anda)'
            : 'Pentadbir Sistem e-Certificate';
    }

    private function validityLabel(): string
    {
        $owner = $this->manager ?? $this->user;
        $start = $owner->package_started_at;
        $end = $owner->package_expires_at;

        if (! $end) {
            $text = 'Tiada tarikh tamat';
        } else {
            $text = ($start ? $this->date($start).' hingga ' : 'Sehingga ').$this->date($end);
        }

        return $this->manager
            ? $text.' (mengikut tempoh akaun '.$this->manager->name.')'
            : $text;
    }

    private function quotaLabel(): string
    {
        if (AccountScope::isSubAdmin($this->user)) {
            $pool = SubAdminPool::summary($this->user);

            return $pool
                ? sprintf('Kolam %s sijil bagi tempoh ini; %s telah diperuntukkan kepada penganjur.', $this->number($pool['total']), $this->number($pool['allocated']))
                : 'Tiada had';
        }

        $summary = CertificateQuota::summary($this->user);

        if (! $summary) {
            return 'Tiada had';
        }

        return sprintf(
            '%s sijil bagi tempoh %s hingga %s (telah digunakan: %s).',
            $this->number($summary['limit']),
            $this->date($summary['start']),
            $this->date($summary['end']),
            $this->number($summary['used'])
        );
    }

    private function quotaExplanation(): string
    {
        $summary = CertificateQuota::summary($this->user);

        if (! $summary && ! AccountScope::isSubAdmin($this->user)) {
            return 'Akaun anda tidak mempunyai had bilangan sijil pada masa ini. Jika had ditetapkan kemudian, baki kuota akan dipaparkan di bar sisi sistem (Bab 9.6, m/s '.self::PAGE['quota'].').';
        }

        $who = $this->manager ? $this->manager->name.', Sub Admin yang menguruskan akaun anda' : 'pentadbir sistem';

        return 'Setiap sijil yang dijana untuk acara anda dikira dalam kuota, termasuk sijil yang kemudiannya dipadam ke Recycle Bin. '
            .'Baki kuota dipaparkan di bar sisi sistem. Apabila kuota habis, pendaftaran peserta tetap diterima tetapi sijil mereka disenaraikan sebagai Waiting for quota '
            .'dan akan dijana serta dihantar secara automatik sebaik sahaja kuota ditambah (Bab 9.6, m/s '.self::PAGE['quota'].'). '
            .(AccountScope::isSubAdmin($this->user)
                ? 'Kuota ditetapkan oleh pentadbir sistem. Cara membahagikan kuota kepada akaun penganjur di bawah anda diterangkan dalam Lampiran F, m/s '.self::PAGE['sub_admin'].'.'
                : 'Kuota ditetapkan oleh '.$who.'. Hubungi mereka jika anda menjangka memerlukan lebih banyak sijil'
                    .($this->manager ? '; kuota yang tidak digunakan boleh dipindahkan semula oleh mereka (Lampiran F, m/s '.self::PAGE['sub_admin'].').' : '.'));
    }

    private function date(?CarbonInterface $date): string
    {
        if (! $date) {
            return '-';
        }

        return $date->day.' '.self::MONTHS[$date->month].' '.$date->year;
    }

    private function number(int $value): string
    {
        return number_format($value);
    }
}
