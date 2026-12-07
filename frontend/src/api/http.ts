export class ApiError extends Error {
  readonly status: number

  constructor(message: string, status: number) {
    super(message)
    this.name = 'ApiError'
    this.status = status
  }
}

export class ValidationError extends ApiError {
  readonly errors: Record<string, string[]>

  constructor(message: string, errors: Record<string, string[]>) {
    super(message, 422)
    this.name = 'ValidationError'
    this.errors = errors
  }

  first(field: string): string | undefined {
    return this.errors[field]?.[0]
  }
}

export class RateLimitError extends ApiError {
  readonly retryAfter: number

  constructor(retryAfter: number) {
    super(`Muitas tentativas. Tente de novo em ${retryAfter} s.`, 429)
    this.name = 'RateLimitError'
    this.retryAfter = retryAfter
  }
}

export class NetworkError extends ApiError {
  constructor() {
    super('Sem conexão com o servidor.', 0)
    this.name = 'NetworkError'
  }
}

let token: string | null = null
let onUnauthorized: (() => void) | null = null

export function setToken(value: string | null): void {
  token = value
}

export function getToken(): string | null {
  return token
}

export function setUnauthorizedHandler(handler: () => void): void {
  onUnauthorized = handler
}

type Query = Record<string, string | number | boolean | null | undefined>

export interface RequestOptions {
  method?: 'GET' | 'POST' | 'DELETE'
  body?: unknown
  query?: Query
}

export async function request<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const url = new URL(`/api/v1${path}`, window.location.origin)
  for (const [key, value] of Object.entries(options.query ?? {})) {
    if (value !== undefined && value !== null && value !== false) url.searchParams.set(key, String(value))
  }

  const headers: Record<string, string> = { Accept: 'application/json' }
  if (options.body !== undefined) headers['Content-Type'] = 'application/json'
  if (token) headers.Authorization = `Bearer ${token}`

  let response: Response
  try {
    response = await fetch(url, {
      method: options.method ?? 'GET',
      headers,
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
    })
  } catch {
    throw new NetworkError()
  }

  if (response.status === 204) return undefined as T

  const payload = await response.json().catch(() => ({}))

  if (response.ok) return payload as T

  switch (response.status) {
    case 401:
      onUnauthorized?.()
      throw new ApiError('Sua sessão expirou. Entre de novo.', 401)
    case 403:
      throw new ApiError('Você não tem acesso a isso.', 403)
    case 404:
      throw new ApiError('Não encontrado.', 404)
    case 422:
      throw new ValidationError(payload.message ?? 'Dados inválidos.', payload.errors ?? {})
    case 429:
      throw new RateLimitError(Number(response.headers.get('Retry-After') ?? 60))
    default:
      throw new ApiError(payload.message || 'Algo deu errado no servidor. Tente de novo.', response.status)
  }
}
