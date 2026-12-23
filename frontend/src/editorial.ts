import type { MediaPhoto } from './types'

export type Copy = { title: string; summary?: string; body: string; cover?: string; cover_alt?: string; tags?: string }
export type PublicEntry = { slug: string; kind: string; locale: string; content: Copy }
export type Entry = { id: number; slug: string; kind: string; locale: string; draft: Copy; published_at: string | null; media?: MediaPhoto | null }
export type Revision = { id: number; action: string; created_at: string; content: Copy; media?: MediaPhoto | null }
export type Review = { id: number; brand: string; model: string; rating: number; body: string; demo: boolean; status?: string }
