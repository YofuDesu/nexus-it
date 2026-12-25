import { initializeCsrf } from './authService'

export const libraryPath = '/knowledge-base'
export const articlesUrl = '/api/knowledge-base/articles'
export const categoriesUrl = '/api/knowledge-base/categories'
export type Status = 'draft' | 'published' | 'archived'
export interface Category {
  id: number
  name: string
  slug: string
  is_active?: boolean
  version?: number
}
type Person = { id: number; name: string }
export interface Article {
  id: number
  title: string
  summary: string
  category: Category
  status: Status
  published_at: string | null
  updated_at: string
  can_edit: boolean
  can_manage_status: boolean
  version?: number
  author?: Person
  publisher?: Person | null
  last_editor?: Person
  archived_at?: string | null
}
export interface Details extends Article {
  body: string
}
export interface ArticlePage {
  data: Article[]
  meta: {
    current_page: number
    last_page: number
    total: number
    per_page: number
  }
}
export function articleUrl(id?: string) {
  return id && /^[1-9]\d*$/.test(id) && Number.isSafeInteger(Number(id))
    ? articlesUrl + '/' + id
    : null
}
export class KnowledgeError extends Error {
  status: number
  fields: Record<string, string[]>
  constructor(
    status: number,
    message: string,
    fields: Record<string, string[]> = {},
  ) {
    super(message)
    this.status = status
    this.fields = fields
  }
}
export async function writeKnowledge<T extends { id: number }>(
  url: string,
  method: 'POST' | 'PATCH',
  values: Record<string, unknown>,
): Promise<T> {
  const token = await initializeCsrf()
  const response = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-XSRF-TOKEN': token,
    },
    body: JSON.stringify(values),
  })
  const payload = await response.json().catch(() => null)
  if (response.ok && Number.isSafeInteger(payload?.data?.id))
    return payload.data
  const messages: Record<number, string> = {
    401: 'Your session expired. Sign in again.',
    403: 'You no longer have permission to make this change.',
    404: 'This record is no longer available.',
    409: 'The record changed or this operation is no longer allowed. Review the latest version.',
    419: 'Your session token expired. Try again.',
    422: 'Check the submitted fields.',
    429: 'Please wait before trying again.',
  }
  const detail =
    response.status === 422
      ? Object.values(payload?.errors ?? {})
          .flat()
          .join(' ')
      : response.status === 409
        ? payload?.message
        : null
  throw new KnowledgeError(
    response.status,
    typeof detail === 'string' && detail
      ? detail
      : messages[response.status] ||
          'Save not confirmed. Check the latest record before retrying.',
    payload?.errors,
  )
}
