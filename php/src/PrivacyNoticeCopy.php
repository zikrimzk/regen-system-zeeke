<?php
declare(strict_types=1);

namespace ReGen;

final class PrivacyNoticeCopy
{
    public const TEXT = [
        'privacyNotice.title' => ['Privacy policy', 'Dasar privasi'],
        'privacyNotice.intro' => [
            'Your career information is used to help you prepare applications and provide the services you choose. Kerjayaku does not sell personal data, use it for advertising or use it to train AI models.',
            'Maklumat kerjaya anda digunakan untuk membantu anda menyediakan permohonan dan menyediakan perkhidmatan yang anda pilih. Kerjayaku tidak menjual data peribadi, menggunakannya untuk pengiklanan atau menggunakannya untuk melatih model AI.',
        ],
        'privacyNotice.updated' => ['Last updated 27 November 2026', 'Dikemas kini pada 27 November 2026'],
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
}
