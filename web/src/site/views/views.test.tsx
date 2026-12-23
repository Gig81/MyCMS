import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';
import type { Schemas } from '../../shared/api';
import { ArticleView } from './Views';

function article(asPage: boolean): Schemas['ResolvedArticleData'] {
  return {
    id: 1,
    title: 'Chi sono',
    slug: 'chi-sono',
    url: 'chi-sono',
    intro_html: '<p>Testo</p>',
    body_html: '',
    published_at: '2010-12-14T10:00:00Z',
    updated_at: '2010-12-14T10:00:00Z',
    category: { id: 2, title: 'Pagine statiche', url: 'categoria/pagine-statiche' },
    tags: [],
    as_page: asPage,
  } as unknown as Schemas['ResolvedArticleData'];
}

function renderArticle(asPage: boolean) {
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter>
        <ArticleView data={{ article: article(asPage) }} />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('articolo usato come pagina (P6, as_page)', () => {
  it('mostra data e categoria per un articolo normale', () => {
    renderArticle(false);
    expect(screen.getByRole('link', { name: 'Pagine statiche' })).toBeInTheDocument();
  });

  it('nasconde data, categoria e tag quando è una pagina', () => {
    renderArticle(true);
    expect(screen.getByRole('heading', { name: 'Chi sono' })).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Pagine statiche' })).toBeNull();
    expect(document.querySelector('time')).toBeNull();
  });
});
