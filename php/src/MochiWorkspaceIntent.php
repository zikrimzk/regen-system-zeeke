<?php
declare(strict_types=1);

namespace ReGen;

/** Resolves candidate requests to destinations owned by the workspace. */
final class MochiWorkspaceIntent
{
    public const SECTIONS = ['personal','summary','education','experience','projects','extracurricular','skills',
        'achievements','certifications','additional','references','review','letter'];

    public static function requested(string $message): ?string
    {
        $review = preg_match('/\b(?:resume|résumé|cv)\b.{0,48}\b(?:ok(?:ay)?|cun|cantik|ready|good|review|semak)\b|\b(?:review|check|assess|rate|semak|nilai)\h+(?:(?:my|the|this|saya|aku)\h+)?(?:resume|résumé|cv)\b/iu', $message);
        $sections = [
            'letter'=>'cover\h+letter|surat\h+iringan',
            'summary'=>'summary|ringkasan|objective|objektif|professional\h+profile',
            'projects'=>'projects?|projek',
            'extracurricular'=>'activities|volunteer(?:ing)?|extracurricular|aktiviti|kokurikulum|sukarelawan',
            'skills'=>'skills?|kemahiran',
            'education'=>'education|eductaion|educaton|pendidikan|kelulusan',
            'achievements'=>'achievements?|awards?|pencapaian|anugerah',
            'certifications'=>'certifications?|certificates?|pensijilan|sijil',
            'additional'=>'more\h+sections|additional\h+(?:sections?|information)|bahagian\h+tambahan',
            'references'=>'references?|referees?|rujukan|perujuk',
            'personal'=>'personal\h+details|butiran\h+peribadi',
            'experience'=>'work\h+experience|employment\h+history|pengalaman\h+kerja|experience|pengalaman',
        ];
        // A teaching passage could live under Experience or More sections.
        $ambiguous = preg_match('/\b(?:teaching\h+experience|pengalaman\h+mengajar)\b/iu', $message);
        $matches = [];
        foreach ($sections as $section => $terms) {
            if ($section === 'experience' && $ambiguous) continue;
            if (preg_match('/\b(?:' . $terms . ')\b/iu', $message)) $matches[] = $section;
        }
        $action = preg_match('/\b(?:open|go\h+to|pergi\h+ke|show|improv\w*|enhance|polish|rewrite|revise|add|draft|edit|update|fill|review|check|semak|kemas\w*|baiki|tambah|betulkan|sunting|buka|tulis|isi|cun|ok(?:ay)?)\b/iu', $message);
        if ($action && count($matches) === 1) return $matches[0];
        if ($review && !$matches && !$ambiguous) return 'review';
        if ($matches === ['projects'] && preg_match('/\b(?:built|build|creat\w*|develop\w*|made|bina|buat|cipta|called|named|nama)\b/iu', $message)) return 'projects';
        if ($matches === ['skills'] && MochiResumeIntake::mentionedSkills($message) !== null) return 'skills';
        if (!$matches && preg_match('/\b(?:(?:i\h+(?:used\h+to\h+|have\h+)?|(?:aku|saya)\h+(?:(?:pernah|dulu)\h+)?)(?:work(?:ed)?|interned|kerja|bekerja|praktikal)\h+(?:(?:at|for|with|dekat|kat|di)\h+))\S/iu', $message)) return 'experience';
        return null;
    }

    public static function review(?array $resume, string $language): array
    {
        $malay = $language === 'ms';
        if ($resume === null) {
            return ['reply'=>$malay ? 'Pilih templat dan simpan resume untuk saya semak.' : 'Choose a template and save a resume so I can review it.',
                'kind'=>'advice','mood'=>'curious'];
        }
        $review = ResumeReview::analyze($resume['resume_data']);
        $intro = $malay ? 'Saya semak resume tersimpan anda menggunakan semakan penulisan Kerjayaku.' : 'I checked your saved resume using Kerjayaku’s writing checks.';
        if ($malay) {
            $tips = [
                'Contact essentials'=>'Lengkapkan nama, e-mel dan nombor telefon.',
                'Role headline'=>'Tambah tajuk yang menerangkan peranan sasaran anda.',
                'Relevant evidence'=>'Terangkan satu sumbangan sebenar daripada kerja, projek, pengajian atau sukarelawan.',
                'Education details'=>'Semak nama kelayakan dan institusi serta status pengajian.',
                'Specific skills'=>'Senaraikan kemahiran yang boleh anda terangkan dengan contoh.',
                'Active wording'=>'Mulakan butiran dengan kata kerja yang menerangkan tindakan anda.',
                'Readable contributions'=>'Ringkaskan setiap butiran kepada satu sumbangan.',
                'Concrete contributions'=>'Terangkan tindakan, konteks dan hasil sebenar jika ada.',
                'Distinct evidence'=>'Buang butiran berulang atau jelaskan sumbangan yang berbeza.',
                'Consistent dates'=>'Semak tarikh yang belum diisi, tidak konsisten atau terbalik.',
            ];
            $priorities = [];
            foreach ($review['checks'] as $check) {
                if ($check['status'] === 'improve' && isset($tips[$check['label']])) $priorities[] = $tips[$check['label']];
            }
        } else $priorities = $review['recommendations'];
        if ($priorities) $reply = $intro . "\n\n" . implode("\n", array_map(static fn(string $tip): string => '• ' . $tip, array_slice($priorities, 0, 3)));
        else $reply = $intro . ' ' . ($malay ? 'Asasnya baik. Sesuaikan contoh dengan jawatan sasaran dan semak PDF sebelum memohon.' : 'The draft has a solid foundation. Tailor your examples to the role and inspect the PDF before applying.');
        return ['reply'=>$reply,'kind'=>'advice','mood'=>'curious'];
    }

    public static function intake(array $input, string $language): ?array
    {
        $message = trim($input['message']);
        $malay = $language === 'ms';
        $history = implode("\n", array_column($input['history'],'text'));
        if (($input['requestedSection'] ?? null) === 'experience' &&
            preg_match('/^(?:mochi[,\h]+)?(?:i\h+(?:used\h+to\h+)?work(?:ed)?\h+at|(?:aku|saya)\h+(?:pernah\h+)?(?:kerja|bekerja)\h+(?:dekat|kat|di))\h+99\h*speed\h*mart\s*[.!]*$/iuD',$message)
            && !preg_match('/99\h*speed\h*mart/iu',$history)) {
            return ['reply'=>$malay ? 'Apakah jawatan anda di 99 Speedmart?' : 'What was your role at 99 Speedmart?',
                'kind'=>'question','mood'=>'curious','sources'=>[['href'=>'https://99speedmart.com.my/about-us/','label'=>'99 Speedmart']]];
        }
        if (($input['requestedSection'] ?? null) === 'projects' &&
            preg_match('/^(?:mochi[,\h]+)?[^\r\n]{0,160}\b(?:called|named|bernama|nama(?:nya| dia))\h+([\p{L}\p{N} .&+()-]{2,80})[.!]*$/iuD',$message,$match)) {
            $name = trim($match[1], " .");
            if ($name === '' || str_contains(mb_strtolower($history),mb_strtolower($name))) return null;
            if (preg_match('/\b(?:using|with|and|which|for|guna|dengan|untuk|dan|yang)\b/iu',$name)) return null;
            return ['reply'=>$malay ? 'Apakah bahagian ' . $name . ' yang anda bina sendiri?' : 'What part of ' . $name . ' did you build yourself?',
                'kind'=>'question','mood'=>'curious'];
        }
        return null;
    }
}
