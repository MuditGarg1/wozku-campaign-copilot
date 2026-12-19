<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Participant;
use Illuminate\Database\Seeder;

class ParticipantSeeder extends Seeder
{
    public function run(): void
    {
        $datasets = [
            'TechNova' => $this->techNovaParticipants(),
            'GrowthSphere' => $this->growthSphereParticipants(),
        ];

        foreach ($datasets as $brandName => $participants) {
            $brand = Brand::where('name', $brandName)->firstOrFail();

            foreach ($participants as $data) {
                $exists = Participant::where('brand_id', $brand->id)
                    ->where('email', $data['email'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                $participant = new Participant([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'notes' => $data['notes'],
                ]);
                $participant->brand_id = $brand->id;
                $participant->save();
            }
        }
    }

    private function techNovaParticipants(): array
    {
        return [
            ['name' => 'Rohan Kulkarni', 'email' => 'rohan.kulkarni@technova-member.example', 'notes' => 'Senior backend engineer; interested in distributed systems.'],
            ['name' => 'Ananya Iyer', 'email' => 'ananya.iyer@technova-member.example', 'notes' => 'Full-stack developer; frequent webinar attendee.'],
            ['name' => 'Kabir Verma', 'email' => 'kabir.verma@technova-member.example', 'notes' => 'DevOps lead focused on container orchestration.'],
            ['name' => 'Sneha Nair', 'email' => 'sneha.nair@technova-member.example', 'notes' => 'Software architect; interested in API scalability.'],
            ['name' => 'Vikram Joshi', 'email' => 'vikram.joshi@technova-member.example', 'notes' => 'Platform engineer exploring generative AI tooling.'],
            ['name' => 'Meera Deshmukh', 'email' => 'meera.deshmukh@technova-member.example', 'notes' => 'Tech lead at a SaaS startup; active community contributor.'],
            ['name' => 'Arjun Malhotra', 'email' => 'arjun.malhotra@technova-member.example', 'notes' => 'Database administrator; prefers hands-on architecture talks.'],
            ['name' => 'Divya Menon', 'email' => 'divya.menon@technova-member.example', 'notes' => 'Cloud engineer; attended multiple Q4 workshops.'],
            ['name' => 'Siddharth Rao', 'email' => 'siddharth.rao@technova-member.example', 'notes' => 'PHP and Laravel developer; interested in queue reliability.'],
            ['name' => 'Neha Kapoor', 'email' => 'neha.kapoor@technova-member.example', 'notes' => 'Frontend engineer working with React and Vite.'],
            ['name' => 'Aditya Bansal', 'email' => 'aditya.bansal@technova-member.example', 'notes' => 'Engineering manager; evaluating developer training tracks.'],
            ['name' => 'Pooja Chawla', 'email' => 'pooja.chawla@technova-member.example', 'notes' => 'QA automation engineer; interested in CI/CD testing.'],
            ['name' => 'Karan Sethi', 'email' => 'karan.sethi@technova-member.example', 'notes' => 'Site reliability engineer; focuses on observability.'],
            ['name' => 'Ishita Ghosh', 'email' => 'ishita.ghosh@technova-member.example', 'notes' => 'Machine learning practitioner exploring LLM workflows.'],
            ['name' => 'Nikhil Bhatia', 'email' => 'nikhil.bhatia@technova-member.example', 'notes' => 'Solutions architect; regular participant in technical sessions.'],
            ['name' => 'Ritu Saxena', 'email' => 'ritu.saxena@technova-member.example', 'notes' => 'Security engineer focused on multi-tenant web apps.'],
            ['name' => 'Varun Khanna', 'email' => 'varun.khanna@technova-member.example', 'notes' => 'Backend developer transitioning to system design roles.'],
            ['name' => 'Tanvi Hegde', 'email' => 'tanvi.hegde@technova-member.example', 'notes' => 'Product engineer interested in AI-assisted workflows.'],
            ['name' => 'Manish Tiwari', 'email' => 'manish.tiwari@technova-member.example', 'notes' => 'Registered for recent webinars; occasional attendee.'],
            ['name' => 'Shreya Kulkarni', 'email' => 'shreya.kulkarni@technova-member.example', 'notes' => 'Mobile developer exploring backend APIs.'],
            ['name' => 'Deepak Mishra', 'email' => 'deepak.mishra@technova-member.example', 'notes' => 'Data engineer; prefers recorded sessions.'],
            ['name' => 'Komal Agarwal', 'email' => 'komal.agarwal@technova-member.example', 'notes' => 'Junior developer; recently joined the community.'],
            ['name' => 'Gaurav Sinha', 'email' => 'gaurav.sinha@technova-member.example', 'notes' => 'Systems programmer; interested in performance tuning.'],
            ['name' => 'Nandini Bose', 'email' => 'nandini.bose@technova-member.example', 'notes' => 'Technical writer; follows developer education events.'],
            ['name' => 'Pranav Reddy', 'email' => 'pranav.reddy@technova-member.example', 'notes' => null],
        ];
    }

    private function growthSphereParticipants(): array
    {
        return [
            ['name' => 'Elena Vance', 'email' => 'elena.vance@growthsphere-member.example', 'notes' => 'Growth marketing director; active in community roundtables.'],
            ['name' => 'Marcus Sterling', 'email' => 'marcus.sterling@growthsphere-member.example', 'notes' => 'Brand strategist focused on B2B retention.'],
            ['name' => 'Clara Chen', 'email' => 'clara.chen@growthsphere-member.example', 'notes' => 'Demand generation lead; frequent webinar participant.'],
            ['name' => 'Daniel Brooks', 'email' => 'daniel.brooks@growthsphere-member.example', 'notes' => 'Lifecycle marketing manager; interested in email automation.'],
            ['name' => 'Sophia Patel', 'email' => 'sophia.patel@growthsphere-member.example', 'notes' => 'Content marketing lead; enjoys case study workshops.'],
            ['name' => 'Liam OConnor', 'email' => 'liam.oconnor@growthsphere-member.example', 'notes' => 'Product marketing specialist; attends monthly briefings.'],
            ['name' => 'Hannah Kim', 'email' => 'hannah.kim@growthsphere-member.example', 'notes' => 'Community manager building partner ecosystems.'],
            ['name' => 'Noah Alvarez', 'email' => 'noah.alvarez@growthsphere-member.example', 'notes' => 'Performance marketer focused on attribution modeling.'],
            ['name' => 'Maya Lin', 'email' => 'maya.lin@growthsphere-member.example', 'notes' => 'Customer success lead; interested in onboarding journeys.'],
            ['name' => 'Ethan Wright', 'email' => 'ethan.wright@growthsphere-member.example', 'notes' => 'Marketing operations analyst; tracks campaign engagement.'],
            ['name' => 'Zoe Bennett', 'email' => 'zoe.bennett@growthsphere-member.example', 'notes' => 'Social media strategist; explores community-led growth.'],
            ['name' => 'Lucas Hayes', 'email' => 'lucas.hayes@growthsphere-member.example', 'notes' => 'Revenue operations lead; attends leadership panels.'],
            ['name' => 'Aria Simmons', 'email' => 'aria.simmons@growthsphere-member.example', 'notes' => 'Digital campaign coordinator; interested in copywriting.'],
            ['name' => 'Oliver Grant', 'email' => 'oliver.grant@growthsphere-member.example', 'notes' => 'Partnerships manager; active in B2B networking events.'],
            ['name' => 'Chloe Foster', 'email' => 'chloe.foster@growthsphere-member.example', 'notes' => 'Brand communications lead; regular workshop attendee.'],
            ['name' => 'Mason Reed', 'email' => 'mason.reed@growthsphere-member.example', 'notes' => 'SEO specialist focused on organic acquisition.'],
            ['name' => 'Nora Jenkins', 'email' => 'nora.jenkins@growthsphere-member.example', 'notes' => 'Customer advocacy manager; interested in review programs.'],
            ['name' => 'Caleb Morris', 'email' => 'caleb.morris@growthsphere-member.example', 'notes' => 'Growth analyst; evaluates retention cohorts.'],
            ['name' => 'Ruby Price', 'email' => 'ruby.price@growthsphere-member.example', 'notes' => 'Event marketing specialist; hosts virtual summits.'],
            ['name' => 'Julian Ross', 'email' => 'julian.ross@growthsphere-member.example', 'notes' => 'VP of Marketing; joined recent strategy webinar.'],
            ['name' => 'Eva Morales', 'email' => 'eva.morales@growthsphere-member.example', 'notes' => 'PR consultant; follows brand community trends.'],
            ['name' => 'Leo Turner', 'email' => 'leo.turner@growthsphere-member.example', 'notes' => 'Freelance copywriter; occasional webinar registrant.'],
            ['name' => 'Grace Murphy', 'email' => 'grace.murphy@growthsphere-member.example', 'notes' => 'Marketing generalist; prefers summary playbooks.'],
            ['name' => 'Owen Bailey', 'email' => 'owen.bailey@growthsphere-member.example', 'notes' => 'Account-based marketing manager.'],
            ['name' => 'Isla Cooper', 'email' => 'isla.cooper@growthsphere-member.example', 'notes' => null],
        ];
    }
}
