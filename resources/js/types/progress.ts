/** Shapes for the Progress page beyond the session-derived numbers. */

/** One Monday-based week in the Mistakes over time chart. */
export interface ProgressMistakeWeek {
    /** The local Monday of the week, as `Y-m-d`. */
    key: string;
    /** A readable label such as “19–25 October 2026”. */
    label: string;
    /** A short label for a chart column, such as “19 Oct”. */
    short_label: string;
}

/**
 * One common mistake and how often it appeared in each chart week.
 * `weeks` is aligned to `ProgressMistakes.weeks`, oldest first.
 */
export interface ProgressMistakeSeries {
    key: string;
    /** What the learner said. */
    said: string;
    /** The correction, when the mistake has one. */
    correction: string;
    /** Appearances across every chart week. */
    total: number;
    weeks: number[];
}

/** The recent session mistakes the chart draws. */
export interface ProgressMistakes {
    weeks: ProgressMistakeWeek[];
    series: ProgressMistakeSeries[];
    /** Whether any session mistake exists at all. */
    has_any: boolean;
    /** Whether any chart week holds an appearance. */
    has_data: boolean;
    /** Whether more than one chart week holds an appearance. */
    has_trend: boolean;
}

/** The week a weekly summary covers. */
export interface ProgressSummaryWeek {
    key: string;
    label: string;
    is_current: boolean;
}

/** What the learner did in one week, using session dates for its activity. */
export interface ProgressWeeklySummary {
    week: ProgressSummaryWeek;
    sessions: number;
    words: number;
    phrases: number;
    grammar_notes: number;
    mistake_appearances: number;
    /** The previous week's appearances, or null when it had none. */
    previous_mistake_appearances: number | null;
}

/**
 * All-time daily, Review a bit more and Quick review activity, kept separate
 * from session-derived numbers and the streak.
 */
export interface ProgressReviewActivity {
    /** One for every rating the review history holds. */
    items_practised: number;
    /** Learner-local days on which at least one rating was first given. */
    review_days: number;
    /** Sittings that ended with every item rated or finished early. */
    reviews_finished: number;
}

/** One honest win, chosen from the learner's real data. */
export type ProgressHighlight =
    | { kind: 'mistake_easing'; previous: number; current: number }
    | { kind: 'longest_streak'; days: number }
    | {
          kind: 'busiest_week';
          sessions: number;
          week: { key: string; label: string };
      };
