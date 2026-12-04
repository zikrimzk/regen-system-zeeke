<?php
declare(strict_types=1);
namespace ReGen;

/** Shared question catalogue: the server validates the same fields the form displays. */
final class ResumeAssistance
{
    public static function catalogue(): array
    {
        $sets = [
            'summary' => ['Summary or objective', 'What kind of job do you want?', 'Tell us a little about your studies or work.', 'What are you good at?', 'Anything else you want an employer to know?'],
            'experience' => ['Work experience', 'What was your job?', 'What did you do in this job?', 'Which tools or skills did you use?', 'Did anything go well because of your work?'],
            'projects' => ['Project', 'What problem or assignment was the project about?', 'Which part did you personally complete?', 'Which tools or methods did you use?', 'How did you test, demonstrate or hand over your work?'],
            'extracurricular' => ['Activities and volunteering', 'What activity did you take part in?', 'What did you do in the activity?', 'Who did you help or work with?', 'What did you finish or learn from it?'],
            'skills' => ['Skills', 'Which skills would you like to include?', 'How have you used these skills?', 'How comfortable are you using them?', 'Any other skills you want to mention?'],
            'achievements' => ['Achievements', 'What achievement are you proud of?', 'How did you earn it?', 'Who gave the award, and when?', 'Anything else about this achievement?'],
            'certifications' => ['Certifications and licences', 'What is the certificate or licence called?', 'Have you received it, or are you still working on it?', 'Who issues it, and what are the dates?', 'What did you learn or get assessed on?'],
            'additional_research' => ['Research', 'What was your research about?', 'What did you do for the research?', 'Is it finished or still in progress?', 'Where and when did you do it?'],
            'additional_publications' => ['Publications', 'What is the title, and who are the authors?', 'Where is it published, or is it still being prepared?', 'What are the date and publication details?', 'Do you need a particular citation style?'],
            'additional_teaching' => ['Teaching', 'What did you teach, and where?', 'What did you do to help students learn?', 'Who did you teach?', 'What dates or results would you like to include?'],
            'additional_presentations' => ['Presentations', 'What was your presentation about?', 'Where and when did you present it?', 'Have you given the presentation yet?', 'What was your part in the presentation?'],
            'additional_funding' => ['Grants and funding', 'What is the grant called, and who offers it?', 'Has it been awarded, or are you still applying?', 'What is your role in the project?', 'Any dates or confirmed amount to include?'],
            'additional_affiliations' => ['Professional affiliations', 'Which organisation do you belong to?', 'What is your membership type or role?', 'Are you still a member? Include dates if you know them.', 'What have you done as a member?'],
            'additional_interests' => ['Relevant interests', 'Which interests would you like to include?', 'How do you spend time on these interests?', 'Why are they useful for this application?', 'Anything else you want to add?'],
            'additional_custom' => ['Additional information', 'What would you like this section to be about?', 'What would you like to tell an employer?', 'Any names, dates or details to include?', 'Anything else that would help us write it?'],
        ];
        // Examples explain the answer without making users learn resume-writing terms.
        $examples = [
            'summary' => ['For example: An internship in marketing, or a senior accounting role.', 'For example: I’m studying business, or I’ve worked in customer service for several years.', 'For example: Excel, explaining ideas clearly, or organising tasks.', 'For example: A project you enjoyed or the work you want to do next.'],
            'experience' => ['For example: Sales assistant at a clothing shop.', 'For example: I helped customers, updated stock records and handled payments.', 'For example: Excel, a booking system or helping customers.', 'For example: I kept stock records up to date. Numbers are optional.'],
            'projects' => ['For example, a TVET assignment to test a stock tracking workflow.', 'For example, I built the spreadsheet and wrote the instructions for my group.', 'For example, Excel formulas or a manual test checklist.', 'For example, I checked sample stock entries and demonstrated the update process to classmates.'],
            'extracurricular' => ['For example: A university club or a community food drive.', 'For example: I registered participants and helped set up the event.', 'For example: Other volunteers, students or local families.', 'For example: I learned to coordinate event tasks.'],
            'skills' => ['For example: Excel, customer service or English.', 'For example: I used Excel to keep stock records during my internship.', 'For example: Beginner in Excel; comfortable speaking English.', 'List only skills you have actually used.'],
            'achievements' => ['For example: A competition prize, scholarship or award.', 'For example: I worked with classmates on a project that won a prize.', 'For example: University project competition, 2025.', 'Include a confirmed placing or result if you know it.'],
            'certifications' => ['Use the name shown on the certificate or licence.', 'For example: Completed, in progress, expected in June, or expired.', 'For example: The training provider, issue date or expiry date.', 'For example: Spreadsheet formulas and data analysis.'],
            'additional_research' => ['For example: A study of how students use online learning.', 'For example: I collected survey responses and analysed the results.', 'For example: Data collection is complete; the report is in progress.', 'For example: A university research project, 2024–2025.'],
            'additional_publications' => ['Copy the exact title and author names in their correct order.', 'For example: Published in a journal, submitted for review, or still being written.', 'Add the year, journal, pages or DOI if you know them.', 'For example: APA. You can leave this blank.'],
            'additional_teaching' => ['For example: Mathematics tutoring at a learning centre.', 'For example: I prepared practice questions and explained difficult topics.', 'For example: Secondary school students or new employees.', 'Include only dates and outcomes you know.'],
            'additional_presentations' => ['For example: A presentation about a student research project.', 'For example: A university seminar in May 2025.', 'For example: Already presented, accepted, or still proposed.', 'For example: I prepared the slides and presented the findings.'],
            'additional_funding' => ['Use the actual grant and funding organisation names.', 'For example: Awarded, application submitted, or decision pending.', 'For example: Research assistant or project applicant.', 'Include only confirmed information that you can share.'],
            'additional_affiliations' => ['Use the actual organisation name.', 'For example: Student member, associate member or committee member.', 'For example: Active member since 2024.', 'For example: I helped organise member workshops.'],
            'additional_interests' => ['For example: Photography, coding projects or community gardening.', 'For example: I volunteer at a community garden on weekends.', 'For example: A hobby related to the role you want.', 'You can leave this blank.'],
            'additional_custom' => ['For example: Mentoring, community work or a career break.', 'A few notes about what you did are enough.', 'Include only facts you want to appear in your resume.', 'You can leave this blank.'],
        ];
        if (InterfaceText::language() === 'ms') {
            $sets = [
                'summary' => ['Ringkasan atau objektif', 'Kerja jenis apa yang anda mahu?', 'Ceritakan sedikit tentang pengajian atau kerja anda.', 'Apakah kelebihan anda?', 'Ada perkara lain yang anda mahu majikan tahu?'],
                'experience' => ['Pengalaman kerja', 'Apakah jawatan anda?', 'Apa tugas anda dalam kerja ini?', 'Alat atau kemahiran apa yang anda gunakan?', 'Ada hasil baik daripada kerja anda?'],
                'projects' => ['Projek', 'Apakah masalah atau tugasan projek ini?', 'Bahagian manakah yang anda siapkan sendiri?', 'Apakah alat atau kaedah yang anda gunakan?', 'Bagaimanakah anda menguji, menunjukkan atau menyerahkan hasil kerja?'],
                'extracurricular' => ['Aktiviti dan kerja sukarela', 'Aktiviti apa yang anda sertai?', 'Apa peranan anda dalam aktiviti itu?', 'Siapa yang anda bantu atau bekerjasama?', 'Apa yang anda siapkan atau pelajari?'],
                'skills' => ['Kemahiran', 'Kemahiran apa yang anda mahu masukkan?', 'Bagaimana anda pernah menggunakan kemahiran ini?', 'Sejauh mana anda mahir menggunakannya?', 'Ada kemahiran lain yang mahu disebut?'],
                'achievements' => ['Pencapaian', 'Pencapaian apa yang anda banggakan?', 'Bagaimana anda memperolehnya?', 'Siapa yang memberi anugerah itu, dan bila?', 'Ada perkara lain tentang pencapaian ini?'],
                'certifications' => ['Sijil dan lesen', 'Apakah nama sijil atau lesen itu?', 'Sudah diperoleh, atau masih dalam proses?', 'Siapa pengeluarnya, dan bila tarikhnya?', 'Apa yang anda pelajari atau dinilai?'],
                'additional_research' => ['Penyelidikan', 'Apakah tajuk atau fokus penyelidikan anda?', 'Apa yang anda lakukan dalam penyelidikan itu?', 'Sudah selesai atau masih berjalan?', 'Di mana dan bila ia dijalankan?'],
                'additional_publications' => ['Penerbitan', 'Apakah tajuknya, dan siapa pengarangnya?', 'Di mana ia diterbitkan, atau masih disediakan?', 'Apakah tarikh dan butiran penerbitannya?', 'Perlu gaya petikan tertentu?'],
                'additional_teaching' => ['Pengajaran', 'Apa yang anda ajar, dan di mana?', 'Apa yang anda lakukan untuk membantu pelajar belajar?', 'Siapa yang anda ajar?', 'Tarikh atau hasil apa yang mahu dimasukkan?'],
                'additional_presentations' => ['Pembentangan', 'Apakah tajuk atau isi pembentangan anda?', 'Di mana dan bila anda membentangkannya?', 'Sudah dibentangkan atau belum?', 'Apa peranan anda dalam pembentangan itu?'],
                'additional_funding' => ['Geran dan pembiayaan', 'Apakah nama geran, dan siapa yang menawarkannya?', 'Sudah diperoleh, atau masih dalam permohonan?', 'Apa peranan anda dalam projek itu?', 'Ada tarikh atau jumlah yang disahkan untuk dimasukkan?'],
                'additional_affiliations' => ['Keahlian profesional', 'Organisasi apa yang anda sertai?', 'Apakah jenis keahlian atau peranan anda?', 'Masih ahli? Masukkan tarikh jika anda tahu.', 'Apa yang pernah anda lakukan sebagai ahli?'],
                'additional_interests' => ['Minat berkaitan', 'Minat apa yang anda mahu masukkan?', 'Bagaimana anda meluangkan masa untuk minat ini?', 'Mengapa ia berguna untuk permohonan ini?', 'Ada perkara lain yang mahu ditambah?'],
                'additional_custom' => ['Maklumat tambahan', 'Apa topik bahagian ini?', 'Apa yang anda mahu majikan tahu?', 'Ada nama, tarikh atau butiran untuk dimasukkan?', 'Ada perkara lain yang boleh membantu kami menulisnya?'],
            ];
            $examples = [
                'summary' => ['Contohnya: latihan industri dalam bidang pemasaran, atau jawatan kanan perakaunan.', 'Contohnya: saya sedang belajar perniagaan, atau sudah beberapa tahun bekerja dalam khidmat pelanggan.', 'Contohnya: Excel, menerangkan idea dengan jelas, atau menyusun tugas.', 'Contohnya: projek yang anda seronok lakukan, atau kerja yang mahu anda buat selepas ini.'],
                'experience' => ['Contohnya: pembantu jualan di kedai pakaian.', 'Contohnya: saya melayan pelanggan, mengemas kini rekod stok dan mengendalikan bayaran.', 'Contohnya: Excel, sistem tempahan atau melayan pelanggan.', 'Contohnya: saya memastikan rekod stok sentiasa terkini. Angka tidak wajib.'],
                'projects' => ['Contohnya, tugasan TVET untuk menguji proses penjejakan stok.', 'Contohnya, saya membina hamparan dan menulis panduan untuk kumpulan.', 'Contohnya, formula Excel atau senarai semak ujian manual.', 'Contohnya, saya menyemak data stok sampel dan menunjukkan cara mengemas kini kepada rakan sekelas.'],
                'extracurricular' => ['Contohnya: kelab universiti atau kutipan makanan komuniti.', 'Contohnya: saya mendaftarkan peserta dan membantu persediaan acara.', 'Contohnya: sukarelawan lain, pelajar atau keluarga setempat.', 'Contohnya: saya belajar menyelaras tugas acara.'],
                'skills' => ['Contohnya: Excel, khidmat pelanggan atau bahasa Inggeris.', 'Contohnya: saya guna Excel untuk menyimpan rekod stok semasa latihan industri.', 'Contohnya: baru belajar Excel; selesa bertutur dalam bahasa Inggeris.', 'Senaraikan hanya kemahiran yang benar-benar pernah anda gunakan.'],
                'achievements' => ['Contohnya: hadiah pertandingan, biasiswa atau anugerah.', 'Contohnya: saya menyiapkan projek bersama rakan sekelas dan projek itu memenangi hadiah.', 'Contohnya: pertandingan projek universiti, 2025.', 'Masukkan kedudukan atau keputusan yang sah jika anda tahu.'],
                'certifications' => ['Guna nama seperti yang tertera pada sijil atau lesen.', 'Contohnya: sudah selesai, sedang diikuti, dijangka pada bulan Jun, atau sudah luput.', 'Contohnya: penyedia latihan, tarikh dikeluarkan atau tarikh luput.', 'Contohnya: formula hamparan dan analisis data.'],
                'additional_research' => ['Contohnya: kajian tentang cara pelajar menggunakan pembelajaran dalam talian.', 'Contohnya: saya mengumpul maklum balas tinjauan dan menganalisis hasilnya.', 'Contohnya: data sudah dikumpul; laporan masih ditulis.', 'Contohnya: projek penyelidikan universiti, 2024–2025.'],
                'additional_publications' => ['Salin tajuk yang tepat dan nama pengarang mengikut susunan yang betul.', 'Contohnya: diterbitkan dalam jurnal, dihantar untuk semakan, atau masih ditulis.', 'Tambah tahun, jurnal, halaman atau DOI jika anda tahu.', 'Contohnya: APA. Boleh dibiarkan kosong.'],
                'additional_teaching' => ['Contohnya: tuisyen Matematik di pusat pembelajaran.', 'Contohnya: saya menyediakan soalan latihan dan menerangkan topik yang sukar.', 'Contohnya: pelajar sekolah menengah atau pekerja baharu.', 'Masukkan hanya tarikh dan hasil yang anda tahu.'],
                'additional_presentations' => ['Contohnya: pembentangan tentang projek penyelidikan pelajar.', 'Contohnya: seminar universiti pada Mei 2025.', 'Contohnya: sudah dibentangkan, diterima, atau masih dicadangkan.', 'Contohnya: saya menyediakan slaid dan membentangkan dapatan.'],
                'additional_funding' => ['Guna nama sebenar geran dan organisasi pembiaya.', 'Contohnya: diluluskan, permohonan dihantar, atau menunggu keputusan.', 'Contohnya: pembantu penyelidik atau pemohon projek.', 'Masukkan hanya maklumat sah yang boleh anda kongsi.'],
                'additional_affiliations' => ['Guna nama sebenar organisasi.', 'Contohnya: ahli pelajar, ahli bersekutu atau ahli jawatankuasa.', 'Contohnya: ahli aktif sejak 2024.', 'Contohnya: saya membantu menganjurkan bengkel untuk ahli.'],
                'additional_interests' => ['Contohnya: fotografi, projek pengekodan atau berkebun komuniti.', 'Contohnya: saya menjadi sukarelawan di kebun komuniti pada hujung minggu.', 'Contohnya: hobi yang berkaitan dengan jawatan yang anda mahu.', 'Boleh dibiarkan kosong.'],
                'additional_custom' => ['Contohnya: bimbingan, kerja komuniti atau rehat kerjaya.', 'Beberapa nota tentang apa yang anda lakukan sudah memadai.', 'Masukkan hanya fakta yang anda mahu muncul dalam resume.', 'Boleh dibiarkan kosong.'],
            ];
        }
        $result = [];
        foreach ($sets as $key => $set) {
            $result[$key] = ['label' => array_shift($set), 'questions' => []];
            foreach ($set as $i => $label) $result[$key]['questions'][] = ['id' => 'answer' . ($i + 1), 'label' => $label, 'example' => $examples[$key][$i], 'required' => $i < 2];
        }
        return $result;
    }

    public static function cleanAnswers(string $section, mixed $raw): array
    {
        $definition = self::catalogue()[$section] ?? null;
        if ($definition === null || !is_array($raw)) throw new OpenAIServiceException('Choose a supported writing section.', 422);
        $answers = [];
        foreach ($definition['questions'] as $question) {
            $value = $raw[$question['id']] ?? '';
            if (!is_string($value) || mb_strlen($value) > 2000) throw new OpenAIServiceException('Keep each answer within 2,000 characters.', 422);
            $value = Sanitizer::cleanText($value, true, 2000);
            if ($question['required'] && mb_strlen($value) < 3) throw new OpenAIServiceException('Add a few words to each of the first two answers, then generate your draft.', 422);
            $answers[$question['label']] = $value;
        }
        if (mb_strlen(implode(' ', $answers)) < 30) throw new OpenAIServiceException('Add a little more detail about your own experience before generating.', 422);
        return $answers;
    }
}
