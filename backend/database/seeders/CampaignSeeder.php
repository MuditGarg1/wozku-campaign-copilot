<?php

namespace Database\Seeders;

use App\Enums\CampaignStatus;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignRecipient;
use App\Models\Participant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class CampaignSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now('UTC');

        $brandsConfig = [
            'TechNova' => [
                'admin_email' => 'admin@technova.example',
                'sent_recipient_count' => 12,
                'sent_subject' => 'Share your feedback on Building Scalable Web Applications',
                'sent_message' => 'Thank you for joining our Building Scalable Web Applications webinar. We would appreciate a quick review of the session.',
            ],
            'GrowthSphere' => [
                'admin_email' => 'admin@growthsphere.example',
                'sent_recipient_count' => 15,
                'sent_subject' => 'We would love your feedback on Digital Marketing Essentials',
                'sent_message' => 'Thanks for attending Digital Marketing Essentials. Please share your thoughts so we can tailor future sessions.',
            ],
        ];

        foreach ($brandsConfig as $brandName => $config) {
            $brand = Brand::where('name', $brandName)->firstOrFail();
            $admin = User::where('brand_id', $brand->id)
                ->where('email', $config['admin_email'])
                ->firstOrFail();

            $participants = Participant::where('brand_id', $brand->id)
                ->orderBy('id')
                ->get();

            // 1. Sent campaign
            $this->seedCampaign(
                brand: $brand,
                admin: $admin,
                name: 'Previous Webinar Feedback Request',
                subject: $config['sent_subject'],
                message: $config['sent_message'],
                status: CampaignStatus::Sent,
                recipients: $participants->take($config['sent_recipient_count']),
                approvedAt: $now->copy()->subDays(2),
                sentAt: $now->copy()->subDay(),
                createDeliveries: true,
            );

            // 2. Draft campaign
            $this->seedCampaign(
                brand: $brand,
                admin: $admin,
                name: 'Upcoming Webinar Invitation',
                subject: "You're invited: Upcoming {$brandName} Live Session",
                message: "Reserve your seat for our upcoming {$brandName} live workshop.",
                status: CampaignStatus::Draft,
                recipients: $participants->slice(0, 5),
                approvedAt: null,
                sentAt: null,
                createDeliveries: false,
            );

            // 3. Approved campaign
            $this->seedCampaign(
                brand: $brand,
                admin: $admin,
                name: 'Community Engagement Follow-up',
                subject: "Next steps with {$brandName}",
                message: "Here are curated resources and upcoming opportunities from {$brandName}.",
                status: CampaignStatus::Approved,
                recipients: $participants->slice(5, 6),
                approvedAt: $now->copy()->subHours(6),
                sentAt: null,
                createDeliveries: false,
            );
        }
    }

    private function seedCampaign(
        Brand $brand,
        User $admin,
        string $name,
        string $subject,
        string $message,
        CampaignStatus $status,
        $recipients,
        ?Carbon $approvedAt,
        ?Carbon $sentAt,
        bool $createDeliveries,
    ): void {
        if (Campaign::where('brand_id', $brand->id)->where('name', $name)->exists()) {
            return;
        }

        $campaign = new Campaign([
            'name' => $name,
            'subject' => $subject,
            'message' => $message,
        ]);
        $campaign->brand_id = $brand->id;
        $campaign->created_by = $admin->id;
        $campaign->status = $status;

        if ($approvedAt !== null) {
            $campaign->approved_by = $admin->id;
            $campaign->approved_at = $approvedAt;
        }

        if ($sentAt !== null) {
            $campaign->sent_at = $sentAt;
        }

        $campaign->save();

        foreach ($recipients as $index => $participant) {
            $recipient = new CampaignRecipient([
                'campaign_id' => $campaign->id,
                'participant_id' => $participant->id,
            ]);
            $recipient->brand_id = $brand->id;
            $recipient->save();

            if ($createDeliveries && $sentAt !== null) {
                CampaignDelivery::create([
                    'campaign_id' => $campaign->id,
                    'participant_id' => $participant->id,
                    'delivered_at' => $sentAt->copy()->addSeconds($index + 1),
                ]);
            }
        }
    }
}
