<?php

use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\QnA\Question;
use App\Models\UserEngagement\User;
use App\Services\Hashtags;
use App\Services\Topics;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One starter article and one starter question for each of the 14 "Life in
 * Korea" topics (2027_01_07 migration), so the topics aren't empty the first
 * time a member visits. Each article is created without a topic and tagged
 * with the topic's own rule hashtag, then run through the normal rule-filing
 * path (Admin > Topics > Activity logs it as source "rule") instead of being
 * assigned a category_id directly — this is also a live check that the rule
 * set actually connects a real post to its topic.
 *
 * Also runs the same rule-filing, once, over existing posts that have no
 * topic yet, so posts written before these topics existed get a chance to
 * match (same effect as Admin > Topics > Settings > "File new posts", run
 * once by hand instead of waiting on it being turned on for old posts).
 */
return new class extends Migration {
    public function up(): void
    {
        if (DB::table('posts')->where('slug', 'like', 'life-in-korea-%')->exists()) {
            return;
        }

        $authorId = DB::table('users')->where('role', 'admin')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');
        if (!$authorId) {
            return;
        }
        $author = User::find($authorId);

        $topics = $this->content();
        $topicIds = [];

        foreach ($topics as $t) {
            $category = Category::where('slug', $t['slug'])->first();
            if (!$category) {
                continue; // the 2027_01_07 migration didn't run or the topic was removed
            }
            $topicIds[] = $category->id;

            $this->makeArticle($author, $t);
            $this->makeQuestion($author, $category, $t);
        }

        if ($topicIds) {
            $this->fileExistingPostsAgainstTheseTopics($topicIds);
        }
    }

    public function down(): void
    {
        DB::table('posts')->where('slug', 'like', 'life-in-korea-%')->delete();
        DB::table('questions')->where('slug', 'like', 'life-in-korea-%')->delete();
    }

    private function makeArticle(User $author, array $t): void
    {
        $post = Post::create([
            'uuid'         => (string) Str::uuid(),
            'author_id'    => $author->id,
            'category_id'  => null, // filed by rule below, not set directly
            'slug'         => 'life-in-korea-' . $t['slug'],
            'title'        => $t['post_title'],
            'excerpt'      => $t['post_excerpt'],
            'body'         => json_encode(array_map(fn ($p) => ['type' => 'paragraph', 'content' => $p], $t['post_body'])),
            'status'       => 'published',
            'post_format'  => 'article',
            'published_at' => now(),
        ]);

        foreach ($t['hashtags'] as $hashtag) {
            if ($tag = Hashtags::findOrCreate($hashtag)) {
                $post->tags()->attach($tag->id);
            }
        }

        app(Topics::class)->fileByRules($post->fresh('tags'));
    }

    private function makeQuestion(User $author, Category $category, array $t): void
    {
        Question::create([
            'user_id'     => $author->id,
            'category_id' => $category->id,
            'title'       => $t['question_title'],
            'slug'        => Str::slug('life-in-korea-' . $t['slug'] . '-' . Str::limit(Str::slug($t['question_title']), 60, '')),
            'content'     => $t['question_body'],
            'status'      => 'open',
        ]);
    }

    /** Same effect as `topics:file-old-posts`, but scoped to just the topics seeded here, and run once regardless of the "File old posts" setting. */
    private function fileExistingPostsAgainstTheseTopics(array $topicIds): void
    {
        $rules = \App\Domains\Blog\Models\TopicRule::whereIn('category_id', $topicIds)->oldest('id')->get();
        $hashtagRules = $rules->where('type', 'hashtag');
        $wordRules = $rules->where('type', 'word');

        Post::withoutTopic()->with('tags')
            ->where('slug', 'not like', 'life-in-korea-%')
            ->limit(2000)
            ->get()
            ->each(function (Post $post) use ($hashtagRules, $wordRules) {
                $hashtags = $post->tags->pluck('name_en')->map(fn ($n) => mb_strtolower($n));
                $rule = $hashtagRules->first(fn ($r) => $hashtags->contains($r->value));

                if (!$rule) {
                    $text = mb_strtolower($post->title . ' ' . $post->excerpt);
                    $rule = $wordRules->first(fn ($r) => str_contains($text, $r->value));
                }

                if ($rule) {
                    $post->update(['category_id' => $rule->category_id]);
                    \App\Domains\Blog\Models\TopicActivityLog::record($post->id, null, $rule->category_id, 'rule');
                }
            });
    }

    private function content(): array
    {
        return [
            [
                'slug' => 'thrifty-living-tricks',
                'hashtags' => ['thriftyliving'],
                'post_title' => '7 Ways Migrant Workers in Korea Stretch Every Won',
                'post_excerpt' => "Small habits that add up — from markets to mobile plans — so more of your paycheck makes it home or into savings.",
                'post_body' => [
                    "Living costs in Korea can eat into savings fast, especially in your first year. The good news is that a handful of small, repeatable habits make a bigger difference over a few months than any single big decision.",
                    "Shop at traditional markets (재래시장) closer to closing time, when stalls often discount produce and fish rather than hold it overnight. Big marts also run weekly discount days — check the app or in-store flyers before a big shop.",
                    "If you don't need a long contract, a prepaid or MVNO SIM plan is usually far cheaper than a big-three carrier plan with a 2-year commitment.",
                    "Cooking at home with simple rice-cooker meals, and splitting a bulk grocery run with roommates or coworkers, cuts the per-person cost noticeably compared to buying small amounts often.",
                    "Most banking apps (including Toss and the major banks' own apps) show a free monthly spending breakdown. Checking it once a month is one of the simplest ways to see where money is actually going.",
                ],
                'question_title' => "What's one thrifty habit that actually saved you money in Korea?",
                'question_body' => "I've been here almost a year and my won just disappears by the 20th of the month. Looking for real tips from people who've figured out how to save — markets, phone plans, anything. What's worked for you?",
            ],
            [
                'slug' => 'grocery-shopping',
                'hashtags' => ['groceryshopping'],
                'post_title' => "Grocery Shopping in Korea: Marts, Markets and What's Cheapest Where",
                'post_excerpt' => "A quick guide to where migrant workers usually get the best price — and which items are worth buying where.",
                'post_body' => [
                    "There are three common places to buy groceries in Korea: big marts (Emart, Homeplus, Lotte Mart), neighborhood supermarkets, and traditional markets (재래시장) — prices and quality differ by item.",
                    "Traditional markets are usually the cheapest for fresh vegetables, fruit and fish, and some stalls carry imported spices many migrant communities look for.",
                    "Big marts run weekly discount days and 1+1 (buy-one-get-one) deals — it's worth a quick check of the app or in-store flyer before you shop, not after.",
                    "Rice, eggs and basic pantry items are often cheaper in bulk at wholesale clubs if you can split the cost with roommates.",
                    "Some cities have Nepali or South Asian grocery stores carrying dal, spices and basmati rice — ask other community members where theirs is if you haven't found one yet.",
                ],
                'question_title' => "Where do you buy dal, spices or basmati rice near you?",
                'question_body' => "New to this area and struggling to find home spices and dal at a fair price. If you know a South Asian or import grocery store nearby, please share the area or name. Also curious which mart has the best vegetable prices.",
            ],
            [
                'slug' => 'everyday-korean-phrases',
                'hashtags' => ['learnkorean'],
                'post_title' => '20 Korean Phrases That Make Daily Life Easier',
                'post_excerpt' => "You don't need fluent Korean to get by — these short phrases cover shopping, work and asking for help.",
                'post_body' => [
                    "Learning Korean takes time, but a handful of short phrases cover most daily situations — at the mart, at work, or asking for directions.",
                    "Greetings and politeness: 안녕하세요 (hello), 감사합니다 (thank you), 죄송합니다 (sorry / excuse me).",
                    "Shopping and money: 얼마예요? (how much is it?), 이거 주세요 (I'll take this one), 영수증 주세요 (receipt, please).",
                    "Asking for help: 도와주세요 (please help me), 한국어를 잘 못해요 (I don't speak Korean well), 천천히 말해주세요 (please speak slowly).",
                    "At work: 네, 알겠습니다 (yes, understood), 몇 시에 끝나요? (what time does it end?).",
                    "Keep these in a small notebook or your phone's notes app. Most people appreciate the effort even if the pronunciation isn't perfect yet.",
                ],
                'question_title' => 'Any good free apps or YouTube channels for learning basic Korean?',
                'question_body' => "I can understand a little but can't really speak yet. Looking for free resources — apps, YouTube channels, anything — that helped you pick up everyday Korean, especially for work and shopping situations.",
            ],
            [
                'slug' => 'buying-a-car',
                'hashtags' => ['buyingacar'],
                'post_title' => 'Buying a Car in Korea as a Foreign Worker: What to Check First',
                'post_excerpt' => 'A used car can make weekend errands and longer commutes much easier — here is what to check before you sign anything.',
                'post_body' => [
                    "A car isn't required for most jobs, but it helps a lot in rural areas with limited bus service, or for weekend trips.",
                    "You'll generally need a valid driver's license (a Korean license, or an approved conversion — see our Driving License Conversion topic), a registered address, and usually a Korean bank account.",
                    "Used car marketplaces let you filter by price, mileage and accident history — always check the accident/repair report before buying, not just the photos.",
                    "Factor in insurance, which can cost more for new or short-term-visa drivers — get a couple of quotes before you commit to a specific car.",
                    "Registration, tax and plates usually go through the dealer or the local vehicle registration office. If your Korean is limited, ask for the key steps in writing.",
                ],
                'question_title' => 'Is it worth buying a car on an E-9/E-7 visa, or is renting/sharing better?',
                'question_body' => "I commute almost an hour each way by bus for a factory job and I'm considering buying a cheap used car. Has anyone done this on a work visa? Was insurance a problem, and was it actually worth it in the end?",
            ],
            [
                'slug' => 'visa-upgrade-paths',
                'hashtags' => ['visaupgrade'],
                'post_title' => 'Moving From E-9 to E-7, and Understanding F-2 Points',
                'post_excerpt' => 'A general look at how workers move from a non-professional work visa toward longer-term status — and why you should always confirm your own eligibility directly.',
                'post_body' => [
                    "Many workers start on an E-9 (non-professional employment) visa under the EPS system. After enough work experience and meeting certain conditions, some become eligible to apply for an E-7 (skilled / specific activity) visa, which usually comes with more flexibility.",
                    "The F-2 visa uses a points system — generally weighing things like income, Korean language ability, education and years in Korea — that can lead toward longer-term residency for some applicants.",
                    "Eligibility rules, required years and point thresholds change over time and depend on your own visa history, so don't rely on secondhand advice alone, including this post.",
                    "Always check your exact eligibility and the current requirements on Hi Korea (hikorea.go.kr) or at your local immigration office — the official site always overrides anything you read or hear elsewhere.",
                    "Keep every document you might eventually need — employment contracts, pay records, Korean test results — organized early, since most applications ask for history going back years.",
                ],
                'question_title' => 'Has anyone successfully moved from E-9 to E-7? What documents did you need?',
                'question_body' => "I've been on E-9 for almost 4 years and my employer mentioned E-7 might be possible. What was your actual document checklist, and roughly how long did the process take for you? Please share your real experience, not just what you've heard.",
            ],
            [
                'slug' => 'gov24-e-government-services',
                'hashtags' => ['gov24'],
                'post_title' => 'What You Can Actually Do on gov24.go.kr',
                'post_excerpt' => "Korea's government service portal lets you request many official documents online — here's what it's useful for.",
                'post_body' => [
                    "Government24 (gov24.go.kr) is Korea's integrated online portal for many civil and government services, in one place instead of visiting several different offices.",
                    "Common uses include issuing certain certificates and checking the status of some applications, without a trip to a government office.",
                    "Some services need a Korean mobile number, a digital certificate, or Korean-style ID verification — if you get stuck, your local community service center (주민센터) can usually help in person.",
                    "The site is mostly in Korean. A translation browser extension, or asking a Korean-speaking coworker for your first attempt, saves a lot of frustration.",
                    "Always double-check that the specific document or service you need is actually available online before assuming — some things still require an in-person visit.",
                ],
                'question_title' => 'Can foreign residents use gov24 for most things, or do some services need a Korean citizen?',
                'question_body' => "I tried signing up on gov24 and got stuck on verification. Does it work well for foreign residents with alien registration, or are a lot of services citizen-only? What's actually usable for us day to day?",
            ],
            [
                'slug' => 'eps-worker-rights',
                'hashtags' => ['epsworker'],
                'post_title' => 'Know-Your-Rights Basics Under the Employment Permit System (EPS)',
                'post_excerpt' => 'A general overview of protections EPS workers have — wages, contracts and where to get help if something feels wrong.',
                'post_body' => [
                    "The Employment Permit System (EPS) is the framework under which many E-9 visa holders are hired to work in Korea, and it comes with specific labor protections.",
                    "In general, EPS workers are entitled to a written employment contract, at least the legal minimum wage, and the same basic labor-law protections — working hours, overtime, industrial accident insurance — as other workers in Korea.",
                    "If your employer isn't following your contract, is withholding pay, or the workplace is unsafe, you can contact the Ministry of Employment and Labor or a local labor office. Migrant worker support centers in many cities can explain your options in your own language.",
                    "Keep copies of your contract, pay stubs and any messages about your working conditions — these matter a great deal if you ever need to file a complaint.",
                    "This is general information, not legal advice. For your specific situation, contact your local labor office, an EPS counseling center, or a migrant worker support organization.",
                ],
                'question_title' => 'My employer is paying me late almost every month — what are my options?',
                'question_body' => "For the past three months my salary has come 1-2 weeks late. It's always 'coming soon' but it's affecting my ability to send money home. Has anyone dealt with this? Who did you contact, and did it actually get resolved?",
            ],
            [
                'slug' => 'local-government-services',
                'hashtags' => ['localgovernment'],
                'post_title' => 'What Your Local Community Center (주민센터) Can Help You With',
                'post_excerpt' => 'Your neighborhood community service center handles more than you might think — here is a quick rundown.',
                'post_body' => [
                    "Every neighborhood has a community service center (주민센터, sometimes called 행정복지센터) that handles many everyday administrative needs.",
                    "Typical services include address registration, certain certificates, and general guidance on local welfare programs you might qualify for.",
                    "Staff don't always speak English, but many cities now provide interpretation support or multilingual leaflets — it's worth asking if one is available before you go.",
                    "If you're not sure which office handles something, the center can usually point you to the right city, county or district department.",
                    "Bring your alien registration card and any relevant documents — most requests move faster when the right paperwork is already in hand.",
                ],
                'question_title' => 'Does my local community center help with anything related to my ARC (alien registration)?',
                'question_body' => "I need to update my address after moving. Can the community center handle that, or do I need to go to the immigration office directly? Trying to figure out which office actually deals with what.",
            ],
            [
                'slug' => 'housing-jeonse-wolse',
                'hashtags' => ['jeonse', 'wolse'],
                'post_title' => "Jeonse vs Wolse: Understanding Korea's Two Main Rental Systems",
                'post_excerpt' => "Korea's housing deposit system can be confusing at first — here's the difference, in plain language.",
                'post_body' => [
                    "Korea has two common rental arrangements that work differently from what most countries use: jeonse (전세) and wolse (월세).",
                    "Jeonse means paying one large lump-sum deposit upfront and no monthly rent — at the end of the lease, the full deposit (minus any agreed damage deductions) is returned to you.",
                    "Wolse means a smaller deposit plus a fixed monthly rent, closer to renting in many other countries — usually more accessible for shorter stays or smaller budgets.",
                    "Always get a written contract, confirm the landlord actually owns the property (ask to see the building registry, 등기부등본), and consider deposit protection insurance if you're paying a large jeonse deposit.",
                    "If anything in the contract is unclear, ask a Korean-speaking friend, your employer, or a local housing support center to review it with you before you sign.",
                ],
                'question_title' => 'Is wolse or jeonse better if I am only planning to stay 1-2 years?',
                'question_body' => "I don't have enough saved for a big jeonse deposit, so I'm leaning wolse. Is that the right call for a shorter stay, and what should I watch out for when signing a wolse contract?",
            ],
            [
                'slug' => 'healthcare-nhis',
                'hashtags' => ['nhis'],
                'post_title' => 'Using National Health Insurance (NHIS) as a Migrant Worker',
                'post_excerpt' => 'Most workers in Korea are automatically enrolled in national health insurance — here is what that actually covers.',
                'post_body' => [
                    "Most employed foreign workers in Korea, including EPS workers, are enrolled in the National Health Insurance Service (NHIS), usually with the premium split between you and your employer.",
                    "NHIS significantly lowers the cost of doctor visits, prescriptions and many treatments compared to paying full price, though it doesn't cover everything.",
                    "Always bring your NHIS card or alien registration card to appointments and pharmacies so the discount is applied correctly.",
                    "If a hospital bill looks wrong, or you're unsure whether something was covered, NHIS customer service and many hospitals offer multilingual support lines.",
                    "This is general information — for your exact coverage and any claims questions, check directly with NHIS (nhis.or.kr) or your workplace HR.",
                ],
                'question_title' => 'Do I need separate private insurance, or is NHIS usually enough?',
                'question_body' => "I've heard mixed opinions — some people say NHIS covers enough for daily life, others say get private insurance too. What's actually been your experience with hospital costs in Korea?",
            ],
            [
                'slug' => 'banking-remittances',
                'hashtags' => ['remittance'],
                'post_title' => 'Opening a Bank Account and Sending Money Home From Korea',
                'post_excerpt' => 'A quick overview of banking basics and remittance options migrant workers commonly use.',
                'post_body' => [
                    "Most migrant workers open a Korean bank account soon after arrival — your employer usually needs one anyway, for direct deposit of your salary.",
                    "Common requirements include your passport, alien registration card, and sometimes a letter from your employer. Some banks are simply more used to serving foreign customers than others.",
                    "For sending money home, options generally include bank wire transfers, dedicated remittance services, and mobile money-transfer apps. Fees and exchange rates vary a lot, so it's worth comparing before each transfer rather than sticking with one out of habit.",
                    "Watch out for the combination of a low advertised fee plus a worse exchange rate — that isn't always the cheapest option overall once you compare the total amount received.",
                    "Keep remittance receipts, especially if you'll ever need proof of income or transfer history later — for visa applications, loans, or tax purposes.",
                ],
                'question_title' => 'Which remittance service actually gives the best rate to send money to Nepal?',
                'question_body' => "I've tried a couple of apps and the rates seem to change constantly. What's worked best for you recently for sending money home — bank transfer or a remittance app? Any hidden fees I should watch for?",
            ],
            [
                'slug' => 'year-end-tax-settlement',
                'hashtags' => ['yearendtax'],
                'post_title' => 'Year-End Tax Settlement (연말정산): What It Is and Why It Matters',
                'post_excerpt' => 'Most salaried workers in Korea go through this every January or February — here is the basic idea.',
                'post_body' => [
                    "Year-end tax settlement (연말정산, yeonmal jeongsan) is an annual process most salaried employees in Korea go through, usually in January or February, to reconcile the tax withheld from your paychecks against what you actually owed for the year.",
                    "If too much tax was withheld during the year, you get a refund. If too little, you may owe an additional amount.",
                    "Your employer's HR or payroll team usually handles the paperwork, but you may need to submit documents for certain deductions you're eligible for.",
                    "Requirements and deductible items change from year to year, so always follow your employer's instructions and the current guidance from the National Tax Service (Hometax) rather than relying on last year's rules.",
                    "If you're unsure what to prepare, ask HR directly — missing a deadline can mean missing out on a refund you were actually owed.",
                ],
                'question_title' => 'What documents does HR usually ask for during year-end tax settlement?',
                'question_body' => "This is my first year-end settlement and I have no idea what to prepare. What did your HR department ask you for, and is there anything people commonly forget that affects their refund?",
            ],
            [
                'slug' => 'driving-license-conversion',
                'hashtags' => ['drivinglicense'],
                'post_title' => 'Converting a Foreign Driving License to a Korean One',
                'post_excerpt' => 'Depending on your home country, you may be able to convert your license instead of retaking the full test.',
                'post_body' => [
                    "Many foreign residents can convert a valid foreign driving license into a Korean one instead of going through the full Korean licensing process from scratch.",
                    "Whether you qualify for a simplified conversion, and how much testing (if any) is required, generally depends on an agreement between Korea and your home country.",
                    "You'll typically need your original license, an official translation, your alien registration card, and sometimes a document confirming the license is genuine from your home country's authority.",
                    "Conversions are usually handled at a local Driver's License Examination Office. Bring every document in advance — missing paperwork usually means a second trip.",
                    "Rules and required documents can change and vary by nationality, so confirm the current requirements for your country directly with the licensing office before you go.",
                ],
                'question_title' => 'Does a Nepali driving license qualify for simplified conversion in Korea?',
                'question_body' => "Trying to find out if I can convert my Nepali license directly or if I need to take the written/practical test here. If anyone has actually done this, what was the process and how long did it take?",
            ],
            [
                'slug' => 'legal-aid',
                'hashtags' => ['legalaid'],
                'post_title' => 'Free and Low-Cost Legal Help for Migrant Workers in Korea',
                'post_excerpt' => "If you're dealing with a workplace, visa or housing dispute, you don't have to handle it alone — here's where to start.",
                'post_body' => [
                    "Legal problems — unpaid wages, contract disputes, housing issues or visa complications — can feel overwhelming, especially in a second language. You have more options for support than you might think.",
                    "The Korea Legal Aid Corporation (대한법률구조공단) provides free or low-cost legal consultation and support to people who qualify, including many foreign residents.",
                    "Migrant worker support centers in many cities offer counseling in multiple languages and can help you understand your situation before you even need a lawyer.",
                    "For workplace-specific issues, your local labor office is often the right first stop, especially for unpaid wages or contract violations.",
                    "Always bring your contract, pay records, and any written communication with you when you seek help — the more documentation you have, the faster someone can actually assist you.",
                    "This is general information, not legal advice. For your specific situation, consult the Korea Legal Aid Corporation, a migrant worker support center, or a licensed attorney.",
                ],
                'question_title' => 'Where can I get free legal advice about an unpaid wages issue?',
                'question_body' => "My former employer still owes me about two months of wages after I changed jobs. I don't know where to start — is there somewhere that offers free consultation for cases like this? Has anyone gone through this process?",
            ],
        ];
    }
};
