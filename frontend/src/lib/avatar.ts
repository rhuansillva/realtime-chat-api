const COLORS = ['#2340e0', '#0f766e', '#9333ea', '#be185d', '#b45309', '#0369a1', '#4d7c0f', '#7c3aed']

export function avatarColor(userId: number): string {
  return COLORS[Math.abs(userId) % COLORS.length]!
}

export function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean)
  const letters = parts.length > 1 ? parts[0]![0]! + parts.at(-1)![0]! : (parts[0] ?? '?').slice(0, 2)
  return letters.toUpperCase()
}
