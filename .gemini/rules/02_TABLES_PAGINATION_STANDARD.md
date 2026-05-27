# 📊 Padrão de Tabelas e Paginação

> [!IMPORTANT]
> Esta regra detalha a implementação técnica de tabelas e paginação. Para a estrutura global de página, consulte o [PHP_DEVELOPER_STANDARD.md](PHP_DEVELOPER_STANDARD.md).

---

## 1. Estrutura de Container

Toda tabela principal deve estar dentro de um card premium com padding `p-5`. Ações globais (como "Novo Registro") devem estar no `page_header` e não dentro do card, para manter a consistência.

```html
<div class="card p-5">
    <!-- Wrapper Responsivo -->
    <div class="table-responsive">
        <table class="premium-table">
            <thead>
                <tr>
                    <!-- Headers com Ordenação (Ver Seção 2) -->
                </tr>
            </thead>
            <tbody>
                <!-- Linhas de Dados -->
            </tbody>
        </table>
    </div>

    <!-- Paginação e Contador (Ver Seção 3) -->
</div>
```

## 2. Ordenação (Sorting)

As tabelas devem suportar ordenação via Query String (`sort` e `order`). Use a função auxiliar na View:

```php
<?php
$renderSortHeader = function($label, $column) use ($sort, $order) {
    $active = ($sort === $column);
    $nextOrder = ($active && $order === 'ASC') ? 'DESC' : 'ASC';
    $icon = $active ? ($order === 'ASC' ? 'chevron-up' : 'chevron-down') : 'chevron-up';
    $url = "?sort=$column&order=$nextOrder";
    
    echo '<th class="sortable ' . ($active ? 'active' : '') . '" onclick="window.location.href=\'' . $url . '\'">';
    echo '<div class="flex items-center gap-2">';
    echo $label;
    echo '<span class="sort-icon"><i data-lucide="' . $icon . '" class="icon-xs"></i></span>';
    echo '</div></th>';
};
?>
```

## 3. Paginação e Contador de Registros

A paginação é gerida pela classe `\App\Core\Pagination` e utiliza o arquivo `pagination.css`.

### 3.1 Implementação na View
```php
<?php if (!empty($pagination)): ?>
    <div class="mt-4 p-5 pt-0">
        <?php echo \App\Core\Pagination::render(
            $pagination['page'], 
            $pagination['totalPages'], 
            SITE_URL . '/seu-modulo', 
            $pagination['totalItems'], 
            $pagination['limit']
        ); ?>
    </div>
<?php endif; ?>
```

### 3.2 Lógica do Controller
```php
$totalItems = $this->repository->countAll($filters);
$pagination = \App\Core\Pagination::getParams($totalItems, 20); // 20 itens por página
$list = $this->repository->findAll($filters, $pagination['limit'], $pagination['offset'], $sort, $order);
```

## 4. Estilos e Classes (tables.css)

- `.premium-table`: Estilo base com bordas suaves e hover animado.
- `.sortable`: Adiciona cursor pointer e destaca o header.
- `.table-responsive`: Garante scroll horizontal em telas menores.
- `.text-nowrap`: Use em colunas com botões de ação para evitar quebra de linha.

## 5. Checklist de Qualidade
1. [ ] A tabela está dentro de `.table-responsive`?
2. [ ] Os headers relevantes possuem o ícone de ordenação?
3. [ ] O rodapé exibe "Mostrando X a Y de Z registros"?
4. [ ] Botões de ação possuem `tooltip` ou ícones claros (Lucide)?

---
*Referência: 00_CORE_CONSTRUCTION_STANDARD.md*
