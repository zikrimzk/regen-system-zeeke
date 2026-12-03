<?php
declare(strict_types=1);

namespace ReGen;

final class PrivacyNoticeCopy
{
    public const TEXT = self::POLICY + self::TERMS;

    private const POLICY = [
        'privacyNotice.title' => ['Privacy policy', 'Dasar privasi'],
        'privacyNotice.intro' => [
            'Your career information is used to help you prepare applications and provide the services you choose. Kerjayaku does not sell personal data, use it for advertising or use it to train AI models.',
            'Maklumat kerjaya anda digunakan untuk membantu anda menyediakan permohonan dan menyediakan perkhidmatan yang anda pilih. Kerjayaku tidak menjual data peribadi, menggunakannya untuk pengiklanan atau menggunakannya untuk melatih model AI.',
        ],
        'privacyNotice.updated' => ['Last updated 3 December 2026', 'Dikemas kini pada 3 Disember 2026'],
        'privacyNotice.languages' => ['Policy languages', 'Bahasa dasar'],
        'privacyNotice.contents' => ['On this page', 'Pada halaman ini'],
        'privacyNotice.collect' => ['What we collect', 'Maklumat yang kami kumpulkan'],
        'privacyNotice.account' => ['Account information', 'Maklumat akaun'],
        'privacyNotice.accountCopy' => [
            'Your name, email address, password hash or linked sign-in details, and the contact and location information you provide. We record account and device activity such as sign-in times, browser information and IP addresses to keep the service secure.',
            'Nama, alamat e-mel, cincangan kata laluan atau butiran log masuk yang dipautkan, serta maklumat hubungan dan lokasi yang anda berikan. Kami merekod aktiviti akaun dan peranti seperti masa log masuk, maklumat pelayar dan alamat IP untuk menjaga keselamatan perkhidmatan.',
        ],
        'privacyNotice.content' => ['Documents and uploads', 'Dokumen dan muat naik'],
        'privacyNotice.contentCopy' => [
            'The resumes, cover letters, career details, photos and other content you enter or upload. We also receive anything you choose to send through support or feedback.',
            'Resume, surat iringan, butiran kerjaya, foto dan kandungan lain yang anda masukkan atau muat naik. Kami juga menerima maklumat yang anda pilih untuk hantar melalui sokongan atau maklum balas.',
        ],
        'privacyNotice.serviceRecords' => ['Service records', 'Rekod perkhidmatan'],
        'privacyNotice.serviceCopy' => [
            'Package access, Coin and feature usage, and payment status or transaction references. We obtain this information from your activity or the provider you use.',
            'Akses pakej, penggunaan Coin dan ciri, serta status pembayaran atau rujukan transaksi. Kami memperoleh maklumat ini daripada aktiviti anda atau penyedia yang anda gunakan.',
        ],
        'privacyNotice.setup' => ['Setup answers', 'Jawapan persediaan akaun'],
        'privacyNotice.setupCopy' => [
            'Your answers to the short setup questions, such as how you heard about Kerjayaku, your career stage and what you want to do first, with any optional note you add. We also record your progress through setup, including whether you claimed or skipped a free package offered there. We use this to suggest your next step and to understand and improve Kerjayaku. Authorised staff can see your answers and overall totals. When setup is on, you need to answer its questions before using the career tools. Your profile, support and payment pages remain available. These answers are included in your data download and removed when you delete your account.',
            'Jawapan anda kepada soalan ringkas persediaan akaun, seperti cara anda mengetahui tentang Kerjayaku, tahap kerjaya anda dan perkara yang ingin anda lakukan dahulu, bersama nota pilihan yang anda tambah. Kami juga merekod kemajuan persediaan anda, termasuk sama ada anda menuntut atau melangkau pakej percuma yang ditawarkan di situ. Kami menggunakan maklumat ini untuk mencadangkan langkah anda yang seterusnya serta untuk memahami dan menambah baik Kerjayaku. Kakitangan yang dibenarkan boleh melihat jawapan anda dan jumlah keseluruhan. Apabila persediaan akaun dihidupkan, anda perlu menjawab soalannya sebelum menggunakan alat kerjaya. Halaman profil, sokongan dan pembayaran anda kekal tersedia. Jawapan ini disertakan dalam muat turun data anda dan dibuang apabila anda memadamkan akaun.',
        ],
        'privacyNotice.use' => ['How we use it', 'Cara kami menggunakan maklumat'],
        'privacyNotice.useCopy' => [
            'We use your information to create and secure your account, build and export the documents you work on, provide features you request, manage package access, handle support and payments, and meet essential reporting and legal obligations.',
            'Kami menggunakan maklumat anda untuk mewujudkan dan melindungi akaun, menyediakan dan mengeksport dokumen yang anda usahakan, menyediakan ciri yang anda minta, mengurus akses pakej, mengendalikan sokongan dan pembayaran, serta memenuhi kewajipan pelaporan penting dan undang-undang.',
        ],
        'privacyNotice.choiceCopy' => [
            'We use the personal details you provide for the task you choose, such as putting your name on your resume. Required fields are marked in the forms. If you leave them empty, the related action may be unavailable. Optional uploads and AI help are your choice.',
            'Kami menggunakan butiran peribadi yang anda berikan untuk tugas yang anda pilih, seperti meletakkan nama anda pada resume. Medan wajib ditandakan dalam borang. Jika anda membiarkannya kosong, tindakan berkaitan mungkin tidak tersedia. Muat naik pilihan dan bantuan AI terpulang kepada anda.',
        ],
        'privacyNotice.ai' => ['AI writing and Mochi', 'Penulisan AI dan Mochi'],
        'privacyNotice.aiCopy' => [
            'When you request AI help, such as Assist Me, Refine Me, a cover letter draft or Mochi chat, Kerjayaku sends the text and career context needed for that request to the OpenAI API. Depending on the feature, this can include education, experience, projects, activities, skills, achievements, certifications and role details.',
            'Apabila anda meminta bantuan AI seperti Assist Me, Refine Me, draf surat iringan atau sembang Mochi, Kerjayaku menghantar teks dan konteks kerjaya yang diperlukan untuk permintaan itu kepada API OpenAI. Bergantung pada ciri, ini boleh meliputi pendidikan, pengalaman, projek, aktiviti, kemahiran, pencapaian, pensijilan dan butiran jawatan.',
        ],
        'privacyNotice.aiChoiceCopy' => [
            'Saved personal details, contact fields, photos and references are excluded from AI context. Mochi can use a field you share or relevant saved resume and selected letter details when you opt in. Recent chat stays in the browser tab for up to 23 hours. If you enable account chat storage, new messages, draft previews and task progress are saved to Kerjayaku and expire 23 hours after you turn it on. Clear chat removes the active account copy and the tab copy. Only the public term you enter is sent for a public spelling lookup. Optional live feedback shares short excerpts. Keep private information out of text you share with AI.',
            'Butiran peribadi tersimpan, medan hubungan, foto dan rujukan dikecualikan daripada konteks AI. Mochi boleh menggunakan medan yang anda kongsi serta butiran resume dan surat yang anda izinkan. Sembang terkini kekal dalam tab pelayar sehingga 23 jam. Jika anda menghidupkan penyimpanan sembang dalam akaun, mesej baharu, pratonton draf dan kemajuan tugas disimpan oleh Kerjayaku dan tamat selepas 23 jam. Kosongkan sembang memadam salinan akaun aktif dan salinan tab. Semakan ejaan awam hanya menghantar istilah yang anda masukkan. Maklum balas langsung ialah pilihan dan berkongsi petikan pendek. Elakkan maklumat peribadi dalam teks yang dikongsi dengan AI.',
        ],
        'privacyNotice.aiRetentionCopy' => [
            'Kerjayaku requests that OpenAI disable response storage for these calls. OpenAI says API data is excluded from model training by default. Its separate abuse-monitoring and legal retention rules can apply. You decide which suggestions to use in your documents.',
            'Kerjayaku meminta OpenAI menyahaktifkan penyimpanan respons untuk panggilan ini. Menurut OpenAI, data API dikecualikan daripada latihan model secara lalai. Peraturan pengekalan untuk pemantauan penyalahgunaan dan tujuan undang-undang OpenAI masih boleh terpakai. Anda memilih cadangan yang ingin digunakan dalam dokumen anda.',
        ],
        'privacyNotice.aiSource' => ['OpenAI API data controls', 'Kawalan data API OpenAI'],
        'privacyNotice.providers' => ['Payments and service providers', 'Pembayaran dan penyedia perkhidmatan'],
        'privacyNotice.paymentCopy' => [
            'When you open hosted checkout, Kerjayaku sends HitPay the package name, amount, currency, order reference and return address. You provide any email, contact or payment details requested on the checkout page directly to HitPay. Kerjayaku receives payment status and transaction references for your order. Card and bank credentials are handled on the checkout provider’s page.',
            'Apabila anda membuka halaman pembayaran, Kerjayaku menghantar nama pakej, amaun, mata wang, rujukan pesanan dan alamat kembali kepada HitPay. Anda memberikan e-mel, maklumat hubungan atau butiran pembayaran yang diminta pada halaman itu terus kepada HitPay. Kerjayaku menerima status pembayaran dan rujukan transaksi bagi pesanan anda. Butiran kad dan kelayakan perbankan dikendalikan pada halaman penyedia pembayaran.',
        ],
        'privacyNotice.paymentSource' => ['HitPay privacy policy', 'Dasar privasi HitPay'],
        'privacyNotice.otherProvidersCopy' => [
            'When enabled, we may use Google for the sign-in option you select or for abuse checks, email providers to deliver account messages, and a private real-time provider to signal new notifications. Location search may send place names you enter to Wikidata. We limit each provider to information needed for its role. We may also disclose information where required by law.',
            'Jika diaktifkan, kami mungkin menggunakan Google untuk pilihan log masuk yang anda pilih atau bagi semakan penyalahgunaan, penyedia e-mel untuk menghantar mesej akaun, dan penyedia masa nyata pada saluran peribadi untuk memaklumkan pemberitahuan baharu. Carian lokasi mungkin menghantar nama tempat yang anda masukkan kepada Wikidata. Kami mengehadkan maklumat setiap penyedia kepada yang diperlukan untuk peranannya. Kami juga mungkin mendedahkan maklumat jika dikehendaki oleh undang-undang.',
        ],
        'privacyNotice.storage' => ['Storage, staff and retention', 'Penyimpanan, kakitangan dan pengekalan'],
        'privacyNotice.storageCopy' => [
            'Kerjayaku is operated in Malaysia by a Malaysia-based team. We keep saved resumes, cover letters and user images in Kerjayaku-controlled systems. Authorised staff have limited access for support, security and operation of the service. Providers may process the limited information described above outside Malaysia.',
            'Kerjayaku dikendalikan di Malaysia oleh pasukan yang berpangkalan di Malaysia. Kami menyimpan resume, surat iringan dan imej pengguna dalam sistem yang dikawal oleh Kerjayaku. Akses kakitangan yang dibenarkan terhad kepada tujuan sokongan, keselamatan dan pengendalian perkhidmatan. Penyedia mungkin memproses maklumat terhad yang diterangkan di atas di luar Malaysia.',
        ],
        'privacyNotice.retentionCopy' => [
            'We keep information while needed for the service or for applicable legal, accounting, dispute or security purposes. Account deletion removes your active account, saved documents and account photos. Financial transactions, required reports and limited audit records may be retained. Unlinked support files are removed by scheduled cleanup. Backups and records held by providers follow their applicable retention schedules.',
            'Kami menyimpan maklumat selama diperlukan untuk perkhidmatan atau untuk tujuan undang-undang, perakaunan, pertikaian atau keselamatan yang berkenaan. Pemadaman akaun membuang akaun aktif, dokumen tersimpan dan foto akaun anda. Transaksi kewangan, laporan yang diperlukan dan rekod audit terhad mungkin dikekalkan. Fail sokongan yang tidak lagi dipautkan dibuang melalui pembersihan berjadual. Sandaran dan rekod yang dipegang oleh penyedia tertakluk pada jadual pengekalan yang berkenaan.',
        ],
        'privacyNotice.rights' => ['Access, correct or delete your data', 'Akses, pembetulan atau pemadaman data'],
        'privacyNotice.rightsCopy' => [
            'You can update your account details in Profile and edit your saved documents in the studios. Contact us to request access, correction, a copy, limits on processing or withdrawal of consent where applicable. We may need to verify your identity before acting on a request.',
            'Anda boleh mengemas kini butiran akaun melalui Profil dan menyunting dokumen tersimpan dalam studio. Hubungi kami untuk memohon akses, pembetulan, salinan data, had pemprosesan atau penarikan balik persetujuan jika berkenaan. Kami mungkin perlu mengesahkan identiti anda sebelum mengambil tindakan terhadap permintaan.',
        ],
        'privacyNotice.deleteCopy' => [
            'To delete your account, open Profile and choose Delete account. If the control is unavailable or you cannot sign in, contact support. Save any documents you want to keep before deleting your account. Copies you have downloaded or shared are managed by you.',
            'Untuk memadam akaun, buka Profil dan pilih Padam akaun. Jika pilihan ini tidak tersedia atau anda tidak boleh log masuk, hubungi sokongan. Simpan dokumen yang ingin dikekalkan sebelum memadam akaun. Salinan yang anda muat turun atau kongsi diuruskan oleh anda.',
        ],
        'privacyNotice.profileAction' => ['Open Profile', 'Buka Profil'],
        'privacyNotice.cookies' => ['Cookies and device choices', 'Kuki dan pilihan peranti'],
        'privacyNotice.cookiesCopy' => [
            'Essential cookies support sign-in, security and your choices. Kerjayaku counts visits on its own servers using a daily code derived from network and browser information. You can choose whether to remember appearance settings or store public pages on this device for offline use. Change your choice through Cookie choices.',
            'Kuki penting menyokong log masuk, keselamatan dan pilihan anda. Kerjayaku mengira lawatan pada pelayannya sendiri menggunakan kod harian yang dijana daripada maklumat rangkaian dan pelayar. Anda boleh memilih sama ada untuk mengingati tetapan paparan atau menyimpan halaman awam pada peranti ini untuk kegunaan luar talian. Ubah pilihan melalui Pilihan kuki.',
        ],
        'privacyNotice.contact' => ['Contact and complaints', 'Hubungan dan aduan'],
        'privacyNotice.contactCopy' => [
            'Zeeke Software Solution operates Kerjayaku. Contact Kerjayaku support for questions and data requests. You can also contact Malaysia’s Personal Data Protection Department if you have a concern about how your data is handled.',
            'Zeeke Software Solution mengendalikan Kerjayaku. Hubungi sokongan Kerjayaku untuk pertanyaan dan permintaan berkaitan data. Anda juga boleh menghubungi Jabatan Perlindungan Data Peribadi Malaysia jika anda bimbang tentang cara data anda dikendalikan.',
        ],
        'privacyNotice.registration' => ['Business registration', 'Pendaftaran perniagaan'],
        'privacyNotice.emailAction' => ['Email Kerjayaku support', 'E-mel sokongan Kerjayaku'],
        'privacyNotice.supportAction' => ['Contact Kerjayaku support', 'Hubungi sokongan Kerjayaku'],
        'privacyNotice.authority' => ['Malaysia Personal Data Protection Department', 'Jabatan Perlindungan Data Peribadi Malaysia'],
        'privacyNotice.changes' => ['We post changes to this policy here and update the date above.', 'Kami menyiarkan perubahan pada dasar ini di sini dan mengemas kini tarikh di atas.'],
    ];

    /** Draft Terms of Use. Items the owner and legal counsel must confirm are listed in docs/PUBLIC_EXPERIENCE_REPORT.md. */
    private const TERMS = [
        'terms.title' => ['Terms of Use', 'Terma Penggunaan'],
        'terms.metaDescription' => ['The terms for using Kerjayaku, including accounts, your documents, AI suggestions, packages and payments.', 'Terma untuk menggunakan Kerjayaku, termasuk akaun, dokumen anda, cadangan AI, pakej dan pembayaran.'],
        'terms.intro' => ['These terms explain how you can use Kerjayaku and what you can expect from us. Please read them before you create an account.', 'Terma ini menerangkan cara anda boleh menggunakan Kerjayaku dan apa yang boleh anda jangkakan daripada kami. Sila baca sebelum mendaftar akaun.'],
        'terms.updated' => ['Last updated 2 December 2026', 'Dikemas kini 2 Disember 2026'],
        'terms.draftTitle' => ['Draft for review', 'Draf untuk semakan'],
        'terms.draft' => ['This version is prepared for review by Zeeke Software Solution and qualified legal counsel. It is not yet final and may change before it takes effect.', 'Versi ini disediakan untuk semakan Zeeke Software Solution dan penasihat undang-undang bertauliah. Ia belum muktamad dan mungkin berubah sebelum berkuat kuasa.'],
        'terms.accountsTitle' => ['Accounts and eligibility', 'Akaun dan kelayakan'],
        'terms.accounts' => ['You need an account to save documents. Give accurate details, keep your password private and tell us if you think someone else has used your account. You must be old enough to agree to these terms under Malaysian law, or have a parent or guardian agree for you.', 'Anda memerlukan akaun untuk menyimpan dokumen. Berikan butiran yang tepat, rahsiakan kata laluan dan beritahu kami jika anda rasa akaun anda telah digunakan orang lain. Anda mesti cukup umur untuk bersetuju dengan terma ini di bawah undang-undang Malaysia, atau mendapat persetujuan ibu bapa atau penjaga.'],
        'terms.contentTitle' => ['Your content', 'Kandungan anda'],
        'terms.content' => ['Your resumes, cover letters, uploads and other content belong to you. You give Kerjayaku permission to store, process and display that content only to run the features you use, such as previews, exports, support and AI help you request. You are responsible for making sure your content is accurate, lawful and yours to share.', 'Resume, surat iringan, muat naik dan kandungan lain anda adalah milik anda. Anda memberi kebenaran kepada Kerjayaku untuk menyimpan, memproses dan memaparkan kandungan itu hanya bagi menjalankan ciri yang anda gunakan, seperti pratonton, eksport, sokongan dan bantuan AI yang anda minta. Anda bertanggungjawab memastikan kandungan anda tepat, sah dan hak anda untuk dikongsi.'],
        'terms.aiTitle' => ['AI suggestions', 'Cadangan AI'],
        'terms.ai' => ['Assist Me, Refine Me, Mochi and other AI features offer suggestions. They can be wrong or incomplete. Review every suggestion before you use it, and only include facts that are true about you. Kerjayaku does not guarantee interviews, job offers or any employer’s decision. How we handle information sent for AI help is explained in the privacy policy.', 'Assist Me, Refine Me, Mochi dan ciri AI lain menawarkan cadangan. Cadangan itu boleh tersilap atau tidak lengkap. Semak setiap cadangan sebelum menggunakannya dan masukkan hanya fakta yang benar tentang diri anda. Kerjayaku tidak menjamin temu duga, tawaran kerja atau keputusan mana-mana majikan. Cara kami mengendalikan maklumat yang dihantar untuk bantuan AI diterangkan dalam dasar privasi.'],
        'terms.useTitle' => ['Acceptable use', 'Penggunaan yang dibenarkan'],
        'terms.use' => ['Do not use Kerjayaku to break the law, to create false or misleading documents, to harm or harass others, to upload material you have no right to share, or to disrupt, probe or overload the service. Do not try to access another person’s account or data, or bypass limits, package access or security controls.', 'Jangan gunakan Kerjayaku untuk melanggar undang-undang, mencipta dokumen palsu atau mengelirukan, mencederakan atau mengganggu orang lain, memuat naik bahan yang anda tiada hak untuk kongsi, atau mengganggu, menguji atau membebankan perkhidmatan. Jangan cuba mengakses akaun atau data orang lain, atau memintas had, akses pakej atau kawalan keselamatan.'],
        'terms.packagesTitle' => ['Packages, Coin and payments', 'Pakej, Coin dan pembayaran'],
        'terms.packages' => ['Each package lists its price in Malaysian ringgit, what it includes, any usage limits and how long it lasts. Payments are completed through HitPay, and your package starts after payment is confirmed. Features, limits and prices can change. A change does not alter a package you have already paid for during its validity period.', 'Setiap pakej menyatakan harga dalam ringgit Malaysia, apa yang disertakan, had penggunaan dan tempoh sahlaku. Pembayaran dilengkapkan melalui HitPay dan pakej anda bermula selepas bayaran disahkan. Ciri, had dan harga boleh berubah. Perubahan tidak menjejaskan pakej yang telah anda bayar sepanjang tempoh sahlakunya.'],
        'terms.refundsTitle' => ['Refunds and cancellation', 'Bayaran balik dan pembatalan'],
        'terms.refunds' => ['Packages are digital and start when payment is confirmed. If you have a problem with a payment or a package, contact support with your order reference and we will review your request.', 'Pakej adalah digital dan bermula apabila bayaran disahkan. Jika anda menghadapi masalah dengan pembayaran atau pakej, hubungi sokongan dengan rujukan pesanan anda dan kami akan menyemak permintaan anda.'],
        'terms.availabilityTitle' => ['Availability and changes', 'Ketersediaan dan perubahan'],
        'terms.availability' => ['We work to keep Kerjayaku available, but it may be unavailable during maintenance or because of problems outside our control. We may add, change or remove features. When we plan maintenance we show a notice and ask you to come back later.', 'Kami berusaha memastikan Kerjayaku sentiasa tersedia, tetapi perkhidmatan mungkin tidak tersedia semasa penyelenggaraan atau kerana masalah di luar kawalan kami. Kami boleh menambah, mengubah atau membuang ciri. Apabila penyelenggaraan dirancang, kami akan memaparkan notis dan meminta anda kembali kemudian.'],
        'terms.endingTitle' => ['Suspension and ending your account', 'Penggantungan dan penamatan akaun'],
        'terms.ending' => ['You can delete your account from Profile at any time. We may suspend or close an account that breaks these terms or puts the service or other people at risk. The privacy policy explains what happens to your data when an account is deleted.', 'Anda boleh memadam akaun daripada Profil pada bila-bila masa. Kami boleh menggantung atau menutup akaun yang melanggar terma ini atau membahayakan perkhidmatan atau orang lain. Dasar privasi menerangkan apa yang berlaku kepada data anda apabila akaun dipadam.'],
        'terms.ipTitle' => ['Our intellectual property', 'Harta intelek kami'],
        'terms.ip' => ['The Kerjayaku name, logo, Mochi, templates, software and site design belong to Zeeke Software Solution or its licensors. You may use the templates to create your own documents. Do not copy, resell or redistribute them.', 'Nama Kerjayaku, logo, Mochi, templat, perisian dan reka bentuk laman adalah milik Zeeke Software Solution atau pemberi lesennya. Anda boleh menggunakan templat untuk mencipta dokumen anda sendiri. Jangan salin, jual semula atau edarkan semula.'],
        'terms.liabilityTitle' => ['Limits of responsibility', 'Had tanggungjawab'],
        'terms.liability' => ['Kerjayaku is provided as available. To the extent the law allows, we are not responsible for indirect or consequential loss, or for outcomes of job applications. Nothing in these terms limits rights you have under Malaysian consumer or other law that cannot be limited.', 'Kerjayaku disediakan sebagaimana ada. Setakat yang dibenarkan undang-undang, kami tidak bertanggungjawab atas kerugian tidak langsung atau berbangkit, atau keputusan permohonan kerja. Tiada apa dalam terma ini mengehadkan hak anda di bawah undang-undang pengguna Malaysia atau undang-undang lain yang tidak boleh dihadkan.'],
        'terms.lawTitle' => ['Governing law', 'Undang-undang terpakai'],
        'terms.law' => ['These terms are governed by the laws of Malaysia. Disputes are handled by the Malaysian courts, unless the law gives you the right to go elsewhere.', 'Terma ini ditadbir oleh undang-undang Malaysia. Pertikaian dikendalikan oleh mahkamah Malaysia, kecuali undang-undang memberi anda hak untuk ke tempat lain.'],
        'terms.changesTitle' => ['Changes to these terms', 'Perubahan pada terma ini'],
        'terms.changes' => ['If we change these terms, we will post the new version here with its date. If you keep using Kerjayaku after a change takes effect, you accept the updated terms.', 'Jika kami mengubah terma ini, kami akan menyiarkan versi baharu di sini beserta tarikhnya. Jika anda terus menggunakan Kerjayaku selepas perubahan berkuat kuasa, anda menerima terma yang dikemas kini.'],
        'terms.contactTitle' => ['Contact us', 'Hubungi kami'],
        'terms.contact' => ['Kerjayaku is operated by Zeeke Software Solution in Malaysia. For questions about these terms, contact support.', 'Kerjayaku dikendalikan oleh Zeeke Software Solution di Malaysia. Untuk soalan tentang terma ini, hubungi sokongan.'],
    ];
}
