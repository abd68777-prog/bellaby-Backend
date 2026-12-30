<?php

namespace App\Enums;

/**
 * Where a legal file stands. The decision is waited for between the sixth stage
 * and the seventh.
 */
enum DisputeStatus: string
{
    case Stage1 = 'STAGE_1';
    case Stage2 = 'STAGE_2';
    case Stage3 = 'STAGE_3';
    case Stage4 = 'STAGE_4';
    case Stage5 = 'STAGE_5';
    case Stage6 = 'STAGE_6';
    case Stage7 = 'STAGE_7';
    case AwaitingDecision = 'AWAITING_DECISION';
    case Closed = 'CLOSED';
    case ClosedResolved = 'CLOSED_RESOLVED';

    /**
     * The stage that estimates the risk.
     */
    public const int RISK_STAGE = 4;

    /**
     * The stage that proposes the solutions, and the last before the recommendation.
     */
    public const int SOLUTIONS_STAGE = 5;

    /**
     * The stage that the recommendation completes.
     */
    public const int RECOMMENDATION_STAGE = 6;

    /**
     * The stage that carrying out the decision completes.
     */
    public const int EXECUTION_STAGE = 7;

    /**
     * @param  int  $stage  From 1 to 7.
     */
    public static function atStage(int $stage): self
    {
        return self::from("STAGE_{$stage}");
    }

    /**
     * Those at any stage, before the decision or after it.
     *
     * @return list<self>
     */
    public static function inProgress(): array
    {
        return array_map(self::atStage(...), range(1, self::EXECUTION_STAGE));
    }

    /**
     * Those that are not up for a decision yet.
     *
     * @return list<self>
     */
    public static function beforeDecision(): array
    {
        return array_map(self::atStage(...), range(1, self::RECOMMENDATION_STAGE));
    }

    /**
     * @return list<self>
     */
    public static function closed(): array
    {
        return [self::Closed, self::ClosedResolved];
    }
}
