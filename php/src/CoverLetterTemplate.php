<?php
declare(strict_types=1);
namespace ReGen;

/** A letter shares the resume's typeface, with its own business-letter geometry. */
final class CoverLetterTemplate
{
    public static function buildHtml(array $resume,array $letter): string
    {
        $resume=Sanitizer::sanitizeResume($resume);$p=$resume['personal'];$settings=$resume['appearance'];
        $template=TemplateCatalog::get($resume['templateId']);$fontKey=$settings['font']==='template'?$template['fontKey']:$settings['font'];
        $font=DocumentFonts::stack($fontKey);$size=DocumentStyle::bodySize($fontKey,(float)$settings['size']);
        $margin=is_numeric($settings['margins'])?(float)$settings['margins']:match($settings['margins']){'compact'=>19,'generous'=>25.4,default=>23};
        $margin=DocumentStyle::margin((float)$margin);
        $leading=$settings['lineHeight']==='template'?match($settings['spacing']){'compact'=>1.25,'comfortable'=>1.45,default=>1.35}+DocumentStyle::extraLeading($fontKey):(float)$settings['lineHeight'];
        $paragraphGap=$settings['sectionGap']!=='template'?(float)$settings['sectionGap']:match($settings['spacing']){'compact'=>8,'comfortable'=>14,default=>11};
        $escape=static fn(mixed $s):string=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $name=$p['fullName']??'';$recipient=trim((string)($letter['recipient']??''))?:'Hiring Manager';
        $dateValue=$letter['letter_date']??substr((string)($letter['created_at']??gmdate('Y-m-d')),0,10);
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',(string)$dateValue,new \DateTimeZone('UTC'));
        // The letter reuses the resume masthead so each design produces a matching pair.
        $headerPersonal=$p;unset($headerPersonal['photoBase64']);
        $content='<header class="letter-heading">'.ResumeTemplate::documentHeader($headerPersonal,$resume['templateId'],$settings).'</header>';
        $content.='<main><p class="letter-date">'.$escape($date?$date->format('j F Y'):'').'</p><div class="letter-recipient"><p>'.$escape($recipient).'</p>';
        if(trim((string)($letter['company']??''))!=='')$content.='<p>'.$escape($letter['company']).'</p>';
        foreach(preg_split('/\R/u',(string)($letter['recipient_address']??''))?:[] as $line)if(trim($line)!=='')$content.='<p>'.$escape(trim($line)).'</p>';
        $content.='</div>';
        if($settings['letterSubject']!=='hide'&&trim((string)($letter['role']??''))!=='')$content.='<p class="letter-subject">Application for '.$escape($letter['role']).'</p>';
        $content.='<p class="letter-greeting">Dear '.$escape($recipient).',</p><div class="letter-body">';
        $paragraphs=array_values(array_filter(preg_split('/\n\s*\n/u',str_replace(["\r\n","\r"],"\n",(string)($letter['body']??'')))?:[],static fn(string $p):bool=>trim($p)!==''));
        $last=array_pop($paragraphs);
        foreach($paragraphs as $paragraph)$content.='<p>'.$escape(preg_replace('/\s*\n\s*/u',' ',trim($paragraph))).'</p>';
        $content.='</div><div class="letter-ending'.($last!==null&&mb_strlen($last)>700?' is-long':'').'"><div class="letter-body">'.($last!==null?'<p>'.$escape(preg_replace('/\s*\n\s*/u',' ',trim($last))).'</p>':'').'</div><div class="letter-closing"><p>'.($settings['letterSignoff']==='regards'?'Kind regards,':($recipient==='Hiring Manager'?'Yours faithfully,':'Yours sincerely,')).'</p><p class="letter-signature">'.$escape($name).'</p></div></div></main>';
        $css=DocumentStyle::base($resume['templateId'],$settings).DocumentStyle::appearance($resume['templateId'],$settings,true)."@page{size:A4 portrait;margin:{$margin}mm}*{box-sizing:border-box}html{background:#fff}body,h1,p,div{margin:0;padding:0}body{font-family:{$font};font-size:{$size}pt;line-height:{$leading};color:#1f1f1f;background:#fff;word-wrap:break-word;overflow-wrap:break-word}p{orphans:3;widows:3}.letter-heading{margin-bottom:22pt;page-break-inside:avoid}.letter-heading .cv-header{margin-bottom:0}.letter-date{margin-bottom:16pt}.letter-recipient{margin-bottom:16pt;page-break-inside:avoid}.letter-recipient p{line-height:1.35}.letter-subject{color:#141414;font-weight:700;margin-bottom:15pt;page-break-after:avoid}.letter-greeting{margin-bottom:12pt;page-break-after:avoid}.letter-body p{margin-bottom:{$paragraphGap}pt;text-align:left;text-indent:0}.letter-ending{page-break-inside:avoid}.letter-ending.is-long{page-break-inside:auto}.letter-closing{margin-top:16pt;page-break-inside:avoid}.letter-signature{margin-top:24pt;font-weight:700;color:#141414}@media screen{body{width:794px;min-height:1123px;margin:auto;padding:{$margin}mm}}";
        $title=$escape(trim((string)$name)===''?'Cover letter':trim((string)$name).' - Cover letter');
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>'.$title.'</title><style>'.$css.'</style></head><body>'.$content.'</body></html>';
    }
}
