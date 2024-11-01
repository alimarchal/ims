<?php

namespace App\Console\Commands;

use App\Mail\IssuedCertificateToday;
use App\Models\IssuedCertificate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendIssuedCertificateEmail extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mail:send-certificate';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send daily issued certificate email';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        try {

            $issued_certificate_list = IssuedCertificate::where('is_emailed','No')->get();
            if ($issued_certificate_list->isNotEmpty()){
                Mail::to('salahuddin_shah@hotmail.com')
                ->cc('mooncreations@gmail.com') // Add the CC recipient here
                ->cc('fareehapervaiz130@gmail.com') // Add the CC recipient here
                    ->bcc('kh.marchal@gmail.com') // Add the BCC recipient here
                    ->send(new IssuedCertificateToday($issued_certificate_list));
                foreach ($issued_certificate_list as $issued_certificate) {
                    $issued_certificate->is_emailed = 'Yes';
                    $issued_certificate->save();
                }

                $this->info('Certificate email sent successfully!');
                return Command::SUCCESS;
            }else{
                $this->info('No Certificate Find');
                return Command::SUCCESS;
            }



        } catch (\Exception $e) {
            $this->error('Failed to send certificate email: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
