import type { VttCue } from '@/lib/vtt';

export interface HeroStoryScene {
    id: number;
    key:
        | 'dream'
        | 'awkward'
        | 'discover'
        | 'practice'
        | 'second-encounter'
        | 'confidence';
    label: string;
    title: string;
    start: number;
    end: number;
    mood: string;
    thought?: string;
    visualHighlights: string[];
}

export const HERO_STORY_DURATION = 78;

export const HERO_STORY_SCENES: HeroStoryScene[] = [
    {
        id: 1,
        key: 'dream',
        label: 'Scene 1 · The Dream',
        title: 'Years of studying, still waiting to speak',
        start: 0,
        end: 13,
        mood: 'Quiet determination',
        thought: 'Books, grammar rules, classes, pronunciation drills…',
        visualHighlights: [
            'Grammar notes & word lists',
            'Listening to classes carefully',
            'Understanding everything on paper',
        ],
    },
    {
        id: 2,
        key: 'awkward',
        label: 'Scene 2 · The Awkward Encounter',
        title: 'When a friendly greeting turns into hesitation',
        start: 13,
        end: 31.5,
        mood: 'Relatable freeze',
        thought: "I understand English, but why can't I speak it confidently?",
        visualHighlights: [
            '"Excuse me, is there a good café nearby?"',
            'Searching for words… translating in his head',
            'Friendly smile, quiet embarrassment',
        ],
    },
    {
        id: 3,
        key: 'discover',
        label: 'Scene 3 · Discovering the App',
        title: 'A personal speaking partner in his pocket',
        start: 31.5,
        end: 45,
        mood: 'Curiosity & relief',
        thought: 'Real scenarios, instant corrections, natural phrasing.',
        visualHighlights: [
            'Interactive AI conversation partner',
            'Instant grammar & sentence corrections',
            'Vocabulary & natural expressions',
        ],
    },
    {
        id: 4,
        key: 'practice',
        label: 'Scene 4 · Consistent Practice',
        title: 'A few honest minutes every day over weeks',
        start: 45,
        end: 59,
        mood: 'Steady growth',
        thought: 'Mistakes become natural phrases you actually remember.',
        visualHighlights: [
            'Practising everyday conversations',
            'Reviewing recurring mistakes',
            'Repeating natural responses aloud',
        ],
    },
    {
        id: 5,
        key: 'second-encounter',
        label: 'Scene 5 · The Second Encounter',
        title: 'Same friendly stranger. Completely different moment.',
        start: 59,
        end: 72,
        mood: 'Warm confidence',
        thought: 'Eye contact, easy laughter, zero mental translation.',
        visualHighlights: [
            '"Sure! There is a great spot two blocks down…"',
            'Natural pace & relaxed eye contact',
            'Enjoying a genuine conversation',
        ],
    },
    {
        id: 6,
        key: 'confidence',
        label: 'Scene 6 · Start Speaking',
        title: 'Stop Learning English. Start Speaking English.',
        start: 72,
        end: 78,
        mood: 'Momentum',
        thought: 'Practice. Improve. Speak with Confidence.',
        visualHighlights: [
            'Spoken English Companion',
            'Your personal English speaking partner',
        ],
    },
];

/**
 * Fallback cues kept in sync with `public/media/hero-story.vtt` so captions
 * render immediately even before network fetch completes or in offline tests.
 */
export const FALLBACK_HERO_CUES: VttCue[] = [
    {
        id: '1',
        start: 0,
        end: 6.5,
        text: 'For years, Aarav read English books, memorized vocabulary lists, and studied grammar rules every evening.',
    },
    {
        id: '2',
        start: 6.5,
        end: 13,
        text: 'He attended classes and took careful notes—he could understand almost everything he read.',
    },
    {
        id: '3',
        start: 13,
        end: 19.5,
        text: 'Then one afternoon in the park, a friendly visitor stopped to ask him for directions and a café recommendation.',
    },
    {
        id: '4',
        start: 19.5,
        end: 26,
        text: 'Aarav knew the words inside his head, yet he froze—hesitating, searching, and stumbling over simple sentences.',
    },
    {
        id: '5',
        start: 26,
        end: 31.5,
        text: 'Walking away disappointed, he asked himself: "I understand English, so why can\'t I speak it confidently?"',
    },
    {
        id: '6',
        start: 31.5,
        end: 38.5,
        text: 'That evening, he discovered Spoken English Companion—a place built for active speaking practice, not just study notes.',
    },
    {
        id: '7',
        start: 38.5,
        end: 45,
        text: 'With real-life scenarios, an interactive AI partner, instant sentence corrections, and natural phrases, he started small.',
    },
    {
        id: '8',
        start: 45,
        end: 52,
        text: 'Week after week, he practised everyday conversations, reviewed his recurring mistakes, and repeated more natural phrasing.',
    },
    {
        id: '9',
        start: 52,
        end: 59,
        text: 'His hesitation faded. Speaking stopped feeling like translation and started feeling like natural conversation.',
    },
    {
        id: '10',
        start: 59,
        end: 65.5,
        text: 'Weeks later, he crossed paths with the same visitor again—this time responding effortlessly, smiling, and keeping eye contact.',
    },
    {
        id: '11',
        start: 65.5,
        end: 72,
        text: 'They laughed and traded stories easily, the visitor pleasantly surprised by his relaxed fluency.',
    },
    {
        id: '12',
        start: 72,
        end: 78,
        text: 'Stop Learning English. Start Speaking English. Practice. Improve. Speak with Confidence.',
    },
];

export interface ProblemPoint {
    title: string;
    description: string;
    innerThought: string;
}

export const PROBLEM_POINTS: ProblemPoint[] = [
    {
        title: 'You understand English, yet freeze when replying',
        description:
            'Reading articles and watching videos feels easy, but turning thoughts into spoken sentences under pressure stalls out.',
        innerThought: '"I knew the answer—why did my mind go blank?"',
    },
    {
        title: 'You translate word by word in your head',
        description:
            'Building a sentence in your native language first slows you down and makes everyday chats feel exhausting.',
        innerThought: '"By the time I translate it, the topic has moved on."',
    },
    {
        title: 'You know grammar rules, not fast recall',
        description:
            'Passing grammar tests is different from choosing the right tense and natural phrasing in half a second.',
        innerThought: '"I know past tense, so why did I say \'go\' again?"',
    },
    {
        title: 'Speaking with foreigners makes you nervous',
        description:
            'Real conversations feel high-stakes when you rarely get low-pressure space to try sentences out loud.',
        innerThought: '"What if they do not understand my accent or phrasing?"',
    },
    {
        title: 'Fear of mistakes keeps you quiet',
        description:
            'Without a calm place to make errors and fix them, it feels safer to nod politely than to speak up.',
        innerThought: '"I would rather stay silent than sound awkward."',
    },
    {
        title: 'Practice moments vanish into scattered notes',
        description:
            'Great tutor corrections get buried in old chat threads or spreadsheets you never reopen.',
        innerThought:
            '"I learned that phrase last month—where did I write it?"',
    },
];

export interface DemoScenario {
    id: string;
    topic: string;
    role: string;
    question: string;
    learnerAnswer: string;
    mistake: {
        whatISaid: string;
        correction: string;
        why: string;
    };
    naturalVersion: string;
    vocabulary: { word: string; meaning: string }[];
    phrase: string;
}

export const DEMO_SCENARIOS: DemoScenario[] = [
    {
        id: 'cafe',
        topic: 'Ordering at a café & small talk',
        role: 'Friendly Barista',
        question:
            'Morning! What can I get started for you today, and are you having a busy week so far?',
        learnerAnswer:
            'Good morning. I want a iced coffee please. Yes, my week is very busy because I am working on a big project since Monday.',
        mistake: {
            whatISaid: 'I am working on a big project since Monday',
            correction: 'I have been working on a big project since Monday',
            why: 'Use present perfect continuous for an action that started in the past and is still continuing now.',
        },
        naturalVersion:
            'Good morning! Could I grab an iced coffee, please? Yeah, it has been a pretty hectic week—I have been working on a big project since Monday.',
        vocabulary: [
            { word: 'hectic', meaning: 'very busy and full of activity' },
            { word: 'grab', meaning: 'casually get or pick up (food/drink)' },
        ],
        phrase: 'Could I grab … please? — polite, natural way to order',
    },
    {
        id: 'interview',
        topic: 'Job interview introduction',
        role: 'Hiring Manager',
        question:
            'Thanks for joining today. Could you tell me about a recent challenge you solved with your team?',
        learnerAnswer:
            'Last month we had a delay problem. I discussed with the client and we made a new plan for finishing on time.',
        mistake: {
            whatISaid: 'I discussed with the client',
            correction:
                'I spoke with the client / I discussed the schedule with the client',
            why: '"Discuss" needs a direct object (what you discussed) before "with someone".',
        },
        naturalVersion:
            'Last month we ran into a timeline delay. I talked through the options with the client, and we put together a revised plan to deliver on schedule.',
        vocabulary: [
            { word: 'run into', meaning: 'unexpectedly encounter a problem' },
            { word: 'revised', meaning: 'updated or adjusted after review' },
        ],
        phrase: 'put together a plan — organize and create a clear approach',
    },
    {
        id: 'travel',
        topic: 'Asking for directions while travelling',
        role: 'Local Passerby',
        question:
            'Hey there, you look a bit lost—are you trying to find the train station or somewhere to eat?',
        learnerAnswer:
            'Yes, I am finding the central station. Is it far by walking from here?',
        mistake: {
            whatISaid:
                'I am finding the central station. Is it far by walking?',
            correction:
                'I am looking for the central station. Is it far on foot?',
            why: '"Looking for" describes searching; "find" is the result. Use "on foot" or "to walk" instead of "by walking".',
        },
        naturalVersion:
            'Hi! Yes, I am looking for the central station. Is it within walking distance from here?',
        vocabulary: [
            {
                word: 'within walking distance',
                meaning: 'close enough to walk to comfortably',
            },
            { word: 'on foot', meaning: 'travelling by walking' },
        ],
        phrase: 'Is it within walking distance? — natural question for directions',
    },
];

export interface FeatureSpotlight {
    title: string;
    tier: 'Free' | 'Premium';
    whatItDoes: string;
    howItWorks: string;
    whyItHelps: string;
}

export const CORE_FEATURES: FeatureSpotlight[] = [
    {
        title: 'AI Conversation Partner',
        tier: 'Premium',
        whatItDoes:
            'Practise realistic, back-and-forth conversations with an interactive AI partner and a speaking 3D avatar.',
        howItWorks:
            'Pick a topic or ask for AI topic ideas. Each question is spoken aloud with word-by-word highlighting, and you can reply by typing or speaking in your browser.',
        whyItHelps:
            'Gives you unlimited, judgment-free speaking practice whenever you have five spare minutes—without waiting for a live class.',
    },
    {
        title: 'Real-Life Conversation Scenarios',
        tier: 'Free',
        whatItDoes:
            'Organize practice around everyday topics like travelling, restaurants, job interviews, shopping, and daily routines.',
        howItWorks:
            'Choose or create shared topics across your Practice Sessions and Notebooks, or follow the guided Paste-in-Order workflow after a chat with any tutor.',
        whyItHelps:
            'Prepares you for the exact conversations you actually face in daily life and work.',
    },
    {
        title: 'Instant Corrections & Natural Phrasing',
        tier: 'Premium',
        whatItDoes:
            'Spots grammatical mistakes and unnatural phrasing, then shows clearer alternatives right beside what you said.',
        howItWorks:
            'In AI Mode, one click fills your Mistakes table (What I said · Correction · Why), natural answer, vocabulary, phrases, and grammar notes—all locked clearly as AI feedback.',
        whyItHelps:
            'Turns every awkward sentence into an immediate, concrete lesson instead of repeating the same error for months.',
    },
    {
        title: 'Vocabulary & Phrase Builder',
        tier: 'Free',
        whatItDoes:
            'Collects words, useful expressions, grammar notes, and common mistakes from both sessions and personal Notebooks.',
        howItWorks:
            'Save words from real conversations or everyday reading in scoped Notebooks, star priority items, add formatted personal notes, and filter Collections by status.',
        whyItHelps:
            'Keeps words tied to their real conversational context so you remember how to use them naturally—not just their dictionary translation.',
    },
    {
        title: 'Personalized Review & Progress',
        tier: 'Premium',
        whatItDoes:
            'Turns your saved mistakes, words, and phrases into 5-minute daily exercises and tracks streaks over time.',
        howItWorks:
            'Practise Flashcards, Fix-the-Mistake, Say-It-Again, and Fill-in-the-Blank cards. Rate each item Hard, Okay, or Easy so difficult items return sooner.',
        whyItHelps:
            'Makes sure improvements actually stick—helping you see recurring mistakes fade week by week.',
    },
    {
        title: 'Speaking Confidence & Data Freedom',
        tier: 'Free',
        whatItDoes:
            'Provides a calm, private space to practise at your own pace with read-aloud playback and full spreadsheet export.',
        howItWorks:
            'Hear any saved question, answer, or phrase read aloud with word highlighting, import past spreadsheet notes, and export your entire learning library anytime.',
        whyItHelps:
            'Removes pressure, fear of judgment, and vendor lock-in so consistency feels effortless.',
    },
];

export interface HowItWorksStep {
    step: string;
    title: string;
    description: string;
    detail: string;
}

export const HOW_IT_WORKS_STEPS: HowItWorksStep[] = [
    {
        step: '01',
        title: 'Choose a Conversation',
        description:
            'Pick a real-life topic—ordering coffee, a job interview, travel—or let AI Mode suggest one.',
        detail: 'Sessions and Notebooks share topics so everything stays organized.',
    },
    {
        step: '02',
        title: 'Start Speaking',
        description:
            'Respond to your AI partner by speaking or typing, or log notes right after a live tutor chat.',
        detail: 'In-browser speech recognition turns your voice into text privately.',
    },
    {
        step: '03',
        title: 'Learn from Your Mistakes',
        description:
            'See what you said next to a clean correction, why it matters, and a more natural way to express it.',
        detail: 'Vocabulary, phrases, and grammar notes save automatically.',
    },
    {
        step: '04',
        title: 'Practise and Improve',
        description:
            'Revisit tough words and recurring mistakes in 5-minute daily reviews until speaking feels automatic.',
        detail: 'Track streaks, practice days, and fading mistakes over time.',
    },
];

export interface ComparisonRow {
    aspect: string;
    traditional: string;
    companion: string;
}

export const COMPARISON_ROWS: ComparisonRow[] = [
    {
        aspect: 'Daily focus',
        traditional: 'Mostly reading grammar rules and passive drills',
        companion: 'Practising real conversations and speaking out loud',
    },
    {
        aspect: 'Vocabulary',
        traditional: 'Memorizing isolated word lists you soon forget',
        companion:
            'Collecting words & phrases inside real conversation context',
    },
    {
        aspect: 'Opportunities',
        traditional: 'Waiting for scheduled classes or a speaking partner',
        companion: 'Practise whenever you have five minutes, day or night',
    },
    {
        aspect: 'Mistakes',
        traditional: 'Fear of sounding awkward keeps you quiet',
        companion: 'A private, judgment-free place to fix errors and repeat',
    },
    {
        aspect: 'Retention',
        traditional:
            'Tutor feedback gets buried in chat history or spreadsheets',
        companion:
            'Every correction, note, and phrase becomes reviewable practice',
    },
];

export interface LearningPrinciple {
    title: string;
    description: string;
}

export const LEARNING_PRINCIPLES: LearningPrinciple[] = [
    {
        title: 'Active speaking beats passive study',
        description:
            'Every screen is designed around producing real answers—not tapping multiple-choice quizzes.',
    },
    {
        title: 'Your own mistakes are your fastest teacher',
        description:
            'Instead of generic drills, Review brings back the exact sentences and words you stumbled over.',
    },
    {
        title: 'Calm, private, and judgment-free',
        description:
            'Your sessions, recordings, and notes belong strictly to your account. Voice transcription stays inside your browser.',
    },
    {
        title: 'Free stays genuinely useful forever',
        description:
            'Core practice logging, Notebooks, Collections, spreadsheet import, and personal data export never require a card.',
    },
];

export interface FaqItem {
    id: string;
    question: string;
    answer: string;
}

export const FAQ_ITEMS: FaqItem[] = [
    {
        id: 'who-for',
        question: 'Who is Spoken English Companion designed for?',
        answer: 'It is built for learners who already understand English reasonably well—through reading, classes, or videos—but hesitate, translate mentally, or freeze when speaking in real conversations.',
    },
    {
        id: 'english-level',
        question: 'Do I need advanced English knowledge? Can beginners use it?',
        answer: 'No advanced level is needed. If you can understand basic sentences and want to build spoken fluency, you can start with everyday topics, listen with read-aloud word highlighting, and practise at your own comfortable pace.',
    },
    {
        id: 'how-ai-works',
        question: 'How does the AI conversation partner work?',
        answer: 'In Premium AI Mode, you choose a topic and an AI partner asks contextual questions spoken by an interactive 3D avatar. You can type or speak your answer (transcribed directly in your browser—audio is never uploaded), and AI fills your Mistakes table, natural phrasing, vocabulary, and grammar notes.',
    },
    {
        id: 'corrections',
        question: 'Will I receive corrections when I make mistakes?',
        answer: 'Yes. Every session organizes mistakes into a clear table showing What I said, the Correction, and Why—alongside a more natural version of your answer. On Free, you can capture tutor feedback manually or via guided paste; on Premium, AI Mode fills it automatically.',
    },
    {
        id: 'daily-time',
        question: 'How much time should I practise every day?',
        answer: 'Even 5 to 10 minutes a day makes a measurable difference. Daily Review is specifically designed around short ~5-minute sittings so consistent practice fits easily into a busy schedule.',
    },
    {
        id: 'free-vs-premium',
        question: 'Is there a free plan, and what is included in Premium?',
        answer: 'Yes! Recording Practice Sessions, creating Notebooks, browsing Collections, importing spreadsheets, read-aloud playback, and exporting all your data are completely free forever. Premium adds AI Mode (topic ideas, AI role-play with 3D avatar, instant feedback autofill), Smart Review exercises, Custom Reviews, and Progress streaks & charts.',
    },
    {
        id: 'trial-and-credits',
        question: 'How do the 7-day free trial and AI credits work?',
        answer: 'New accounts can try Premium free for 7 days with 250 practice credits and no credit card required (once per account). Paid plans grant monthly credits for AI calls. If your credits hit zero, only AI Mode pauses—your sessions, notebooks, Collections, and export keep working, and optional $1.00 (75-credit) top-ups are available at your plan limit.',
    },
    {
        id: 'ai-without-cost',
        question: 'Can I use AI without spending credits?',
        answer: 'Yes! With Premium, you can use AI Template (AI-Assisted Creation) next to Add question at no credit cost—even if your AI credits run out. It generates a ready-to-copy prompt for your own AI tool (such as ChatGPT, Gemini, or Claude). Paste the JSON response or upload the downloaded file back into the app to automatically fill your questions, answers, feedback, mistakes, vocabulary, phrases, grammar notes, and even set or refine your session topic.',
    },
    {
        id: 'cancel-anytime',
        question:
            'Can I upgrade, downgrade, or cancel my subscription anytime?',
        answer: 'Yes. Upgrades take effect immediately with prorated credits, downgrades apply at your next monthly renewal, and you can cancel anytime from Plans—keeping Premium access until the end of the period you already paid for. When Premium ends, your notes and data remain untouched and exportable.',
    },
    {
        id: 'mobile',
        question: 'Can I practise on mobile devices?',
        answer: 'Yes. Every screen—including Practice Sessions, Notebooks, Collections, Review exercises, and AI Mode—is designed mobile-first so you can practise comfortably on a phone, tablet, or desktop browser.',
    },
];
