/** GH₵ 120 when the amount is whole, GH₵ 120.50 when it has pesewas. */
export function formatPrice(pesewas, currency = 'GHS') {
  const amount = (Number(pesewas) || 0) / 100
  const hasPesewas = Math.round(amount * 100) % 100 !== 0
  const symbol = currency === 'GHS' ? 'GH₵' : currency
  const text = amount.toLocaleString('en-GH', {
    minimumFractionDigits: hasPesewas ? 2 : 0,
    maximumFractionDigits: 2,
  })
  return `${symbol} ${text}`
}

/** 312 -> "5 min", 3412 -> "57 min", 5400 -> "1 h 30 min". */
export function formatDuration(seconds) {
  const total = Math.max(0, Math.round(Number(seconds) || 0))
  if (total < 60) return `${total} sec`
  const minutes = Math.round(total / 60)
  if (minutes < 60) return `${minutes} min`
  const hours = Math.floor(minutes / 60)
  const rest = minutes % 60
  return rest === 0 ? `${hours} h` : `${hours} h ${rest} min`
}

export function lessonMeta(lessonCount, totalSeconds) {
  return `${lessonCount} ${lessonCount === 1 ? 'lesson' : 'lessons'}, ${formatDuration(totalSeconds)}`
}

export function progressText(completed, total) {
  return `${completed} of ${total} lessons`
}

/** Only allow redirects inside this site. */
export function safeNext(next, fallback = '/learn') {
  if (typeof next === 'string' && next.startsWith('/') && !next.startsWith('//')) return next
  return fallback
}
