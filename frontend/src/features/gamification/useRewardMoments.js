import { useEffect } from 'react'
import { useAuth } from '../../hooks/useAuth'
import { useCelebration } from '../../hooks/useCelebration'
import { newlyEarned, readSeen, writeSeen } from '../../lib/celebrations'

/**
 * Celebrate badges earned and levels reached since this device last saw the
 * EcoPoints summary. The first visit only records what is already earned,
 * so nobody is greeted with a pile of old badges.
 */
export function useRewardMoments(summary) {
  const { user } = useAuth()
  const { celebrate } = useCelebration()

  useEffect(() => {
    if (!summary || !user) return
    const badgesKey = `${user.id}.badges`
    const levelKey = `${user.id}.level`
    const earnedIds = (summary.badges ?? []).filter((badge) => badge.earned_at).map((badge) => badge.id)
    const seenBadges = readSeen(badgesKey)
    const seenLevel = readSeen(levelKey)

    if (Array.isArray(seenBadges)) {
      newlyEarned(seenBadges, summary.badges).forEach((badge) =>
        celebrate({
          tone: 'points',
          badgeIcon: badge.icon,
          eyebrow: 'New badge',
          title: badge.name,
          message: badge.description,
        }),
      )
    }

    const level = summary.level
    if (level && typeof seenLevel === 'number' && level.level > seenLevel) {
      celebrate({
        tone: 'success',
        eyebrow: `Level ${level.level}`,
        title: `You are now a ${level.name}!`,
        message: level.next_name ? `${level.next_min - level.points} more EcoPoints to become a ${level.next_name}.` : 'You reached the highest level. Thank you for everything you do.',
      })
    }

    writeSeen(badgesKey, earnedIds)
    if (level) writeSeen(levelKey, level.level)
  }, [summary, user, celebrate])
}
