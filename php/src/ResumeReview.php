<?php
declare(strict_types=1);
namespace ReGen;

/** Local writing heuristics, not a vendor ATS test, truth verifier or grammar checker. */
final class ResumeReview
{
    private const VERBS='achieved advised analyzed analysed assessed assisted audited automated authored built calculated coached collaborated coordinated created delivered designed developed directed documented edited evaluated facilitated guided implemented improved increased investigated launched led maintained managed mentored moderated negotiated optimized optimised organized organised planned prepared presented produced published reconciled reduced researched resolved reviewed scheduled simplified spearheaded supported taught tested trained tutored updated wrote';

    private const MALAY_VERBS='bekerjasama berkolaborasi berunding melaksanakan melancarkan melaporkan melatih melayan melayani memantau memaparkan memasang memasarkan memastikan membaiki membangunkan membantu membentangkan memberi memberikan membersihkan membimbing membina membuat memenangi memeriksa memfailkan memfasilitasi memimpin memperbaiki memperkemas memperkemaskan memperkenalkan memperkukuh memperkukuhkan mempermudah mempermudahkan memperoleh memprogram mempromosikan memproses memudahkan memulakan menaip menambah menambahbaik menangani menasihati mencapai mencipta mendokumentasikan menerangkan menerbitkan menetapkan mengadakan mengajar menganalisa menganalisis menganjurkan mengaturcara mengaudit mengautomasikan mengawal mengawasi mengedarkan mengekalkan mengemas mengemaskini mengendalikan mengetuai menggubal menghantar menghasilkan menghidang mengintegrasikan mengira mengkaji mengkonfigurasi mengoptimumkan menguji mengumpul mengumpulkan mengurangkan mengurus menguruskan menilai meningkatkan meninjau menjadualkan menjalankan menjana menjawab menjual menterjemah menterjemahkan menulis menyampaikan menyediakan menyelaras menyelaraskan menyelenggara menyelenggarakan menyelesaikan menyelia menyelidik menyemak menyenggara menyiapkan menyiasat menyokong menyumbang menyunting menyusun merancang merangka merawat merekabentuk merekacipta merekod merekodkan merundingkan';

    /** Bahasa Melayu wording for the report. English stays the stable identifier that other services match on. */
    private const MALAY=[
        'Contact essentials'=>'Maklumat hubungan asas',
        'Name, a valid email format and a plausible phone length are present.'=>'Nama, e-mel dengan format yang sah dan nombor telefon yang munasabah panjangnya sudah ada.',
        'Check your name, email format and phone number.'=>'Semak nama, format e-mel dan nombor telefon anda.',
        'Add your name, a valid email and a reachable phone number.'=>'Tambah nama, e-mel yang sah dan nombor telefon yang boleh dihubungi.',
        'Role headline'=>'Tajuk jawatan',
        'A role headline is present; confirm it describes your actual background or clearly states your target.'=>'Tajuk jawatan sudah ada. Pastikan ia menggambarkan latar belakang sebenar anda atau menyatakan sasaran dengan jelas.',
        'A concise role headline would clarify the application.'=>'Tajuk jawatan yang ringkas akan memperjelas permohonan anda.',
        'Add a clear role headline without inflating your title or experience.'=>'Tambah tajuk jawatan yang jelas tanpa membesar-besarkan jawatan atau pengalaman anda.',
        'Focused objective'=>'Objektif yang terarah',
        'Focused profile'=>'Profil yang terarah',
        'The profile is short enough to scan. Check that it adds relevant evidence.'=>'Profil cukup ringkas untuk dibaca sepintas lalu. Pastikan ia menambah bukti yang berkaitan.',
        'Keep the profile concise and specific; a short useful objective is valid.'=>'Pastikan profil ringkas dan khusus. Objektif yang pendek tetapi berguna sudah memadai.',
        'Use a few focused sentences connecting real strengths to the role. Avoid padding or generic praise.'=>'Gunakan beberapa ayat padat yang mengaitkan kekuatan sebenar anda dengan jawatan. Elakkan ayat pengisi atau pujian umum.',
        'Optional profile'=>'Profil tidak wajib',
        'A summary or objective is optional. Add one only if it explains your fit.'=>'Ringkasan atau objektif tidak wajib. Tambah hanya jika ia menjelaskan kesesuaian anda.',
        'Relevant evidence'=>'Bukti yang berkaitan',
        'Work, projects, volunteering or academic contributions provide material to assess.'=>'Sumbangan daripada kerja, projek, kerja sukarela atau bidang akademik sudah boleh dinilai.',
        'A title alone does not explain a contribution.'=>'Nama jawatan sahaja tidak menerangkan sumbangan anda.',
        'Describe a real contribution from work, a project, study or volunteering. Paid employment is not required.'=>'Terangkan satu sumbangan sebenar daripada kerja, projek, pengajian atau kerja sukarela. Pengalaman kerja bergaji tidak diwajibkan.',
        'Education details'=>'Butiran pendidikan',
        'Qualification and institution names are present. Grades remain optional.'=>'Nama kelayakan dan institusi sudah ada. Gred tidak wajib.',
        'Check the qualification and institution names.'=>'Semak nama kelayakan dan institusi.',
        'Complete the official qualification and institution names. Keep studying and completed qualifications distinct.'=>'Lengkapkan nama rasmi kelayakan dan institusi. Bezakan pengajian yang masih berjalan daripada yang sudah tamat.',
        'Education is useful for the selected application type.'=>'Butiran pendidikan berguna untuk jenis permohonan yang dipilih.',
        'Add your current or highest relevant qualification, including an expected completion date where appropriate.'=>'Tambah kelayakan semasa atau tertinggi yang berkaitan, termasuk tarikh dijangka tamat jika sesuai.',
        'Education'=>'Pendidikan',
        'Include relevant education when useful or requested; it is not a universal completeness requirement.'=>'Masukkan pendidikan yang berkaitan jika berguna atau diminta. Ia bukan syarat untuk setiap resume.',
        'Specific skills'=>'Kemahiran khusus',
        'Skills are listed. Verify relevance and support them with examples.'=>'Kemahiran sudah disenaraikan. Pastikan ia berkaitan dan disokong dengan contoh.',
        'Specific tools, methods or other relevant skills would help.'=>'Nyatakan alat, kaedah atau kemahiran lain yang berkaitan.',
        'List skills you can explain and use. Do not add a job requirement unless it is true of you.'=>'Senaraikan kemahiran yang boleh anda gunakan dan terangkan. Jangan masukkan syarat jawatan jika anda tidak memilikinya.',
        'Readable contributions'=>'Butiran mudah dibaca',
        '%d of %d contribution bullets are within a useful scanning length.'=>'%d daripada %d butiran sumbangan cukup ringkas untuk dibaca sepintas lalu.',
        'Keep each contribution to one main idea. Shorten long points without losing context or a genuine result.'=>'Hadkan setiap butiran kepada satu idea utama. Pendekkan butiran yang panjang tanpa menghilangkan konteks atau hasil sebenar.',
        'Active wording'=>'Ayat bermula dengan tindakan',
        '%d of %d contribution bullets start with a recognised action verb; this is a limited local check.'=>'%d daripada %d butiran bermula dengan kata kerja tindakan Bahasa Melayu atau Inggeris yang dikenali. Semakan ringkas ini ada hadnya.',
        'Start contributions with a specific action such as prepared, built, supported, researched or taught. Preserve your actual level of responsibility.'=>'Mulakan butiran dengan tindakan yang khusus, contohnya menyediakan, membina, menyokong, mengkaji atau mengajar. Kekalkan tahap tanggungjawab anda yang sebenar.',
        'Concrete contributions'=>'Sumbangan yang jelas',
        'At least one point describes an action with supporting context. Numbers are not required.'=>'Sekurang-kurangnya satu butiran menerangkan tindakan beserta konteksnya. Angka tidak diwajibkan.',
        'Give an action some context or an evidenced outcome.'=>'Tambah konteks atau hasil yang boleh dibuktikan pada tindakan anda.',
        'Explain what you did, how or for whom, and the result when known. Qualitative evidence is valid; never invent a metric.'=>'Terangkan apa yang anda buat, caranya atau untuk siapa, serta hasilnya jika diketahui. Bukti tanpa angka pun sah. Jangan sekali-kali mereka angka.',
        'Distinct evidence'=>'Butiran tidak berulang',
        'No identical contribution bullets were found.'=>'Tiada butiran sumbangan yang sama ditemui.',
        '%d repeated contribution bullets were found.'=>'%d butiran sumbangan berulang ditemui.',
        'Remove duplicated points or explain a distinct contribution for each entry.'=>'Buang butiran yang berulang atau terangkan sumbangan yang berbeza bagi setiap entri.',
        'Contribution style'=>'Gaya penulisan sumbangan',
        'Descriptive academic entries can be valid without action-led bullets. Check that your own contribution and status are clear.'=>'Entri akademik berbentuk huraian boleh diterima walaupun tidak dimulakan dengan kata kerja. Pastikan sumbangan dan status anda jelas.',
        'Use consistent year or year-month dates, or Present for an ongoing role.'=>'Seragamkan tarikh dalam format tahun atau tahun-bulan, atau tulis Present untuk jawatan yang masih disandang.',
        'An end date is earlier than its start date.'=>'Ada tarikh tamat yang lebih awal daripada tarikh mula.',
        'Check missing work dates; use Present only for a genuinely ongoing role.'=>'Semak tarikh kerja yang belum diisi. Gunakan Present hanya untuk jawatan yang benar-benar masih disandang.',
        'Year-only and month-year dates are mixed; use a consistent level of detail where known.'=>'Ada tarikh dengan tahun sahaja dan ada yang dengan bulan. Seragamkan jika anda tahu bulannya.',
        'Consistent dates'=>'Tarikh yang seragam',
        'Supplied dates have consistent recognised formats and plausible ordering within each entry.'=>'Format tarikh yang diisi seragam dan susunannya munasabah dalam setiap entri.',
        'Review missing, inconsistent or reversed dates. Confirm every date against your own records.'=>'Semak tarikh yang tiada, tidak seragam atau terbalik. Sahkan setiap tarikh dengan rekod anda sendiri.',
        'Entry order'=>'Susunan entri',
        'Some dated entries are not newest first. Choose Newest first in Document settings, or keep a deliberate order. No gap explanation is assumed.'=>'Sesetengah entri tidak disusun daripada yang terbaharu. Pilih “Terbaharu dahulu dalam PDF” di tetapan dokumen, atau kekalkan susunan anda jika disengajakan. Anda tidak diandaikan perlu menjelaskan sebarang jurang masa.',
        'Targeting'=>'Sasaran jawatan',
        'Job notes are available to guide AI relevance. They do not prove applicant skills or produce a job-match score.'=>'Nota jawatan sudah ada untuk membantu AI memilih perkara yang relevan. Ia tidak membuktikan kemahiran pemohon dan tidak menghasilkan skor padanan jawatan.',
        'Add a job description in Document settings to give AI a target. General editing still works without it.'=>'Tambah huraian jawatan di tetapan dokumen supaya AI ada sasaran. Suntingan umum tetap boleh dibuat tanpanya.',
        'Document length'=>'Panjang dokumen',
        'Academic CVs can be longer. Follow discipline and employer requirements; retain accurate research and publication status.'=>'CV akademik boleh lebih panjang. Ikut keperluan bidang dan majikan, serta nyatakan status penyelidikan dan penerbitan dengan tepat.',
        'For most job applications, keep relevant material concise, often one or two pages. Review the actual PDF; no automatic page limit is enforced.'=>'Bagi kebanyakan permohonan kerja, ringkaskan kandungan yang berkaitan, lazimnya dalam satu atau dua muka surat. Semak PDF sebenar. Tiada had muka surat dikenakan secara automatik.',
        'Export structure'=>'Struktur PDF',
        'Kerjayaku uses one reading column, standard headings and selectable PDF text. This check has not parsed your exported PDF in an employer ATS.'=>'Kerjayaku menggunakan satu lajur bacaan, tajuk bahagian standard dan teks PDF yang boleh dipilih. Semakan ini tidak menguji PDF anda dalam sistem ATS majikan.',
        'Photo'=>'Foto',
        'This design has a portrait layout. Choose a text-only design for online applications unless the employer or local convention requests a photo.'=>'Reka bentuk ini ada ruang foto. Untuk permohonan dalam talian, pilih reka bentuk tanpa foto melainkan diminta oleh majikan atau menjadi amalan setempat.',
        'References'=>'Perujuk',
        'Include referees only when requested or appropriate for this application, and obtain their permission.'=>'Masukkan perujuk hanya jika diminta atau sesuai untuk permohonan ini, dan minta izin mereka dahulu.',
        'Human proofreading'=>'Semakan sendiri',
        'Check names, links, dates, grammar, punctuation and every factual claim. Local checks cannot verify truth or certify spelling and grammar.'=>'Semak nama, pautan, tarikh, tatabahasa, tanda baca dan setiap fakta. Semakan ini tidak boleh mengesahkan kebenaran atau menjamin ejaan dan tatabahasa.',
        'Strong foundation'=>'Asas yang kukuh',
        'Worth refining'=>'Boleh diperkemas',
        'Developing'=>'Sedang dibina',
        'Needs attention'=>'Perlu perhatian',
        'Your draft has a clear foundation. Check its accuracy, tailor the evidence and inspect the actual PDF before applying.'=>'Asas draf anda sudah jelas. Pastikan butirannya tepat, sesuaikan bukti dengan jawatan dan semak PDF sebenar sebelum memohon.',
        'Use the priority edits to make your real qualifications easier to assess. The checklist measures writing signals, not hiring chances or an employer ATS result.'=>'Ikut cadangan keutamaan supaya kelayakan sebenar anda lebih mudah dinilai. Senarai semak ini mengukur mutu penulisan, bukan peluang diterima bekerja atau keputusan ATS majikan.',
    ];

    public static function analyze(array $value,string $language='en'): array
    {
        $r=Sanitizer::sanitizeResume($value);$p=$r['personal'];$writing=$r['writing'];
        $checks=[];$recommendations=[];$strengths=[];$points=0;$possible=0;
        $say=static fn(string $english): string=>$language==='ms'?(self::MALAY[$english]??$english):$english;
        $add=static function(string $label,bool $pass,int $weight,string $detail,string $advice)use(&$checks,&$recommendations,&$strengths,&$points,&$possible,$say):void{
            $label=$say($label);$detail=$say($detail);$advice=$say($advice);
            $possible+=$weight;if($pass){$points+=$weight;$strengths[]=$label;}else{$recommendations[]=$advice;}
            $checks[]=['label'=>$label,'status'=>$pass?'pass':'improve','detail'=>$detail];
        };
        $info=static function(string $label,string $detail)use(&$checks,$say):void{$checks[]=['label'=>$say($label),'status'=>'info','detail'=>$say($detail)];};
        $phone=preg_replace('/\D/','',$p['phone']);
        $contact=$p['fullName']!==''&&filter_var($p['email'],FILTER_VALIDATE_EMAIL)!==false&&strlen($phone)>=7&&strlen($phone)<=15;
        $add('Contact essentials',$contact,18,$contact?'Name, a valid email format and a plausible phone length are present.':'Check your name, email format and phone number.','Add your name, a valid email and a reachable phone number.');
        $add('Role headline',$p['jobTitle']!=='',6,$p['jobTitle']!==''?'A role headline is present; confirm it describes your actual background or clearly states your target.':'A concise role headline would clarify the application.','Add a clear role headline without inflating your title or experience.');
        if($r['summary']!==''){
            $words=self::words($r['summary']);$max=$writing['profileType']==='objective'?65:90;
            $pass=$words>=12&&$words<=$max;
            $add($writing['profileType']==='objective'?'Focused objective':'Focused profile',$pass,8,$pass?'The profile is short enough to scan. Check that it adds relevant evidence.':'Keep the profile concise and specific; a short useful objective is valid.','Use a few focused sentences connecting real strengths to the role. Avoid padding or generic praise.');
        }else{$info('Optional profile','A summary or objective is optional. Add one only if it explains your fit.');}

        $evidence=[];$bullets=[];
        foreach(['experience','projects','extracurricular'] as $section){
            foreach($r[$section] as $entry){
                $text=trim(($entry['description']??'').' '.implode(' ',$entry['bullets']??[]));
                if(self::words($text)>=4)$evidence[]=$text;
                foreach($entry['bullets']??[] as $bullet)if(trim($bullet)!=='')$bullets[]=$bullet;
            }
        }
        foreach($r['additional'] as $block)if(in_array($block['kind'],['research','teaching','publications','presentations','funding'],true))foreach($block['items'] as $item)if(self::words($item)>=4)$evidence[]=$item;
        $hasEvidence=$evidence!==[];
        $add('Relevant evidence',$hasEvidence,22,$hasEvidence?'Work, projects, volunteering or academic contributions provide material to assess.':'A title alone does not explain a contribution.','Describe a real contribution from work, a project, study or volunteering. Paid employment is not required.');
        if($r['education']!==[]){
            $complete=count(array_filter($r['education'],static fn($e)=>$e['degree']!==''&&$e['institution']!==''))===count($r['education']);
            $add('Education details',$complete,6,$complete?'Qualification and institution names are present. Grades remain optional.':'Check the qualification and institution names.','Complete the official qualification and institution names. Keep studying and completed qualifications distinct.');
        }elseif($writing['careerStage']==='graduate'||$writing['documentType']==='academic-cv'){
            $add('Education details',false,6,'Education is useful for the selected application type.','Add your current or highest relevant qualification, including an expected completion date where appropriate.');
        }else{$info('Education','Include relevant education when useful or requested; it is not a universal completeness requirement.');}

        $skillValues=[];
        foreach(['technical','software','interpersonal','language'] as $key)if($r['skills'][$key]!=='')$skillValues[]=$r['skills'][$key];
        foreach($r['skills']['custom'] as $item)if($item['value']!=='')$skillValues[]=$item['value'];
        $hasSkills=$skillValues!==[];
        $add('Specific skills',$hasSkills,12,$hasSkills?'Skills are listed. Verify relevance and support them with examples.':'Specific tools, methods or other relevant skills would help.','List skills you can explain and use. Do not add a job requirement unless it is true of you.');

        if($bullets!==[]){
            $clear=count(array_filter($bullets,static fn($b)=>self::words($b)>=4&&self::words($b)<=40));
            $ratio=$clear/count($bullets);
            $add('Readable contributions',$ratio>=.75,12,sprintf($say('%d of %d contribution bullets are within a useful scanning length.'),$clear,count($bullets)),'Keep each contribution to one main idea. Shorten long points without losing context or a genuine result.');
            $actions=count(array_filter($bullets,static fn($b)=>self::action($b)));
            $add('Active wording',$actions/count($bullets)>=.5,8,sprintf($say('%d of %d contribution bullets start with a recognised action verb; this is a limited local check.'),$actions,count($bullets)),'Start contributions with a specific action such as prepared, built, supported, researched or taught. Preserve your actual level of responsibility.');
            $concrete=count(array_filter($bullets,static fn($b)=>self::words($b)>=8&&self::action($b)));
            $add('Concrete contributions',$concrete>0,10,$concrete>0?'At least one point describes an action with supporting context. Numbers are not required.':'Give an action some context or an evidenced outcome.','Explain what you did, how or for whom, and the result when known. Qualitative evidence is valid; never invent a metric.');
            $duplicates=count($bullets)-count(array_unique(array_map(static fn($b)=>mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',$b))),$bullets)));
            $add('Distinct evidence',$duplicates===0,5,$duplicates===0?'No identical contribution bullets were found.':sprintf($say('%d repeated contribution bullets were found.'),$duplicates),'Remove duplicated points or explain a distinct contribution for each entry.');
        }elseif($hasEvidence){$info('Contribution style','Descriptive academic entries can be valid without action-led bullets. Check that your own contribution and status are clear.');}

        $dateIssues=[];$dateStyles=[];$outOfOrder=false;
        foreach(['experience','education'] as $section){
            $last=null;
            foreach($r[$section] as $entry){
                $start=trim($entry['startDate']??'');$end=trim($entry['endDate']??'');
                foreach([$start,$end] as $date){
                    if($date==='')continue;
                    if(ResumeWriting::dateValue($date)===null)$dateIssues[]='Use consistent year or year-month dates, or Present for an ongoing role.';
                    elseif(!preg_match('/^(present|current|ongoing)$/i',$date))$dateStyles[]=strlen($date)===4?'year':'month';
                }
                $a=ResumeWriting::dateValue($start);$b=ResumeWriting::dateValue($end);
                if($a!==null&&$b!==null&&$a>$b)$dateIssues[]='An end date is earlier than its start date.';
                if($section==='experience'&&($start===''||$end===''))$dateIssues[]='Check missing work dates; use Present only for a genuinely ongoing role.';
                $key=$b??$a;
                if($key!==null){if($last!==null&&$key>$last)$outOfOrder=true;$last=$key;}
            }
        }
        if(count(array_unique($dateStyles))>1)$dateIssues[]='Year-only and month-year dates are mixed; use a consistent level of detail where known.';
        if($r['experience']!==[]||$r['education']!==[])$add('Consistent dates',$dateIssues===[],8,$dateIssues===[]?'Supplied dates have consistent recognised formats and plausible ordering within each entry.':implode(' ',array_map($say,array_unique($dateIssues))),'Review missing, inconsistent or reversed dates. Confirm every date against your own records.');
        if($outOfOrder&&$writing['dateOrder']==='entered')$info('Entry order','Some dated entries are not newest first. Choose Newest first in Document settings, or keep a deliberate order. No gap explanation is assumed.');
        $info('Targeting',$writing['jobDescription']!==''?'Job notes are available to guide AI relevance. They do not prove applicant skills or produce a job-match score.':'Add a job description in Document settings to give AI a target. General editing still works without it.');
        $info('Document length',$writing['documentType']==='academic-cv'?'Academic CVs can be longer. Follow discipline and employer requirements; retain accurate research and publication status.':'For most job applications, keep relevant material concise, often one or two pages. Review the actual PDF; no automatic page limit is enforced.');
        $info('Export structure','Kerjayaku uses one reading column, standard headings and selectable PDF text. This check has not parsed your exported PDF in an employer ATS.');
        if($r['showPhoto'])$info('Photo','This design has a portrait layout. Choose a text-only design for online applications unless the employer or local convention requests a photo.');
        if($r['references']!==[])$info('References','Include referees only when requested or appropriate for this application, and obtain their permission.');
        $info('Human proofreading','Check names, links, dates, grammar, punctuation and every factual claim. Local checks cannot verify truth or certify spelling and grammar.');

        $score=$possible?max(0,min(100,(int)round($points*100/$possible))):0;
        // OPTIONAL FIELDS AND CERTIFICATION YEARS NEVER RAISE THE SCORE AS EVIDENCE.
        if(!$hasEvidence)$score=min($score,54);
        if(!$contact)$score=min($score,69);
        $label=$score>=85?'Strong foundation':($score>=70?'Worth refining':($score>=55?'Developing':'Needs attention'));
        return ['score'=>$score,'label'=>$say($label),'summary'=>$say($score>=85?'Your draft has a clear foundation. Check its accuracy, tailor the evidence and inspect the actual PDF before applying.':'Use the priority edits to make your real qualifications easier to assess. The checklist measures writing signals, not hiring chances or an employer ATS result.'),
            'checks'=>$checks,'recommendations'=>array_slice(array_values(array_unique($recommendations)),0,5),'strengths'=>array_slice($strengths,0,4),'reviewKind'=>'local-writing-readiness'];
    }

    private static function action(string $text): bool
    {
        // Malay openers: skip "telah/turut/berjaya/pernah" and join the two-word verbs. "Mereka" alone means "they".
        $text=preg_replace(['/^(?:(?:telah|turut|berjaya|pernah)\s+)+/u','/^bekerja\s+sama\b/u','/^mereka\s+(bentuk|cipta)\b/u'],['','bekerjasama','mereka$1'],ltrim(mb_strtolower($text)))??'';
        preg_match('/^([\p{L}-]+)/u',$text,$match);$word=$match[1]??'';
        if(in_array($word,explode(' ',self::MALAY_VERBS),true))return true;
        $verbs=explode(' ',self::VERBS.' achieveanalyze analyse assess automate author build calculate coach collaborate coordinate create deliver design develop document edit evaluate implement improve increase investigate launch lead maintain manage mentor negotiate optimize optimise organize organise plan prepare present produce reconcile reduce research resolve review schedule simplify support teach test train tutor update write');
        if(in_array($word,$verbs,true))return true;
        foreach($verbs as $verb)if(in_array($word,[$verb.'s',$verb.'es',preg_replace('/y$/','ies',$verb)],true))return true;
        return false;
    }

    private static function words(string $text): int
    {
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'+.-]*/u',$text,$m);return count($m[0]??[]);
    }
}
