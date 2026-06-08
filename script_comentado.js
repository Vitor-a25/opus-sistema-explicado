// ============================================================
// OPUS - script.js
// JavaScript da página inicial (index.php)
// Responsável pela busca e filtro de serviços
// ============================================================

// Busca os elementos do DOM (estrutura HTML) pelos seus IDs
const input  = document.getElementById('searchInput');    // Campo de texto da busca
const filter = document.getElementById('categoryFilter'); // Select de categoria
const grid   = document.getElementById('servicesGrid');   // Container dos cards de serviço

// ============================================================
// FUNÇÃO filterCards() — Filtra os cards de serviço visíveis
// Executada ao digitar no campo ou mudar a categoria
// ============================================================
function filterCards() {
    // Pega o texto digitado em minúsculas para comparação sem diferenciar maiúsculas
    const term = input ? input.value.toLowerCase() : '';

    // Pega o valor selecionado no filtro de categoria ('todos' ou ID da categoria)
    const cat  = filter ? filter.value : 'todos';

    // Seleciona todos os cards de serviço dentro do grid
    const cards = grid ? grid.querySelectorAll('.service-card') : [];

    let visible = 0; // Contador de cards visíveis

    // Itera sobre cada card e decide se mostra ou esconde
    cards.forEach(card => {
        // Pega o texto do título e descrição do card em minúsculas
        const name = card.querySelector('h3')?.textContent.toLowerCase() || '';
        const desc = card.querySelector('p')?.textContent.toLowerCase()  || '';

        // Pega o data-cat do card (categoria associada)
        const cardCat = card.dataset.cat || '';

        // Verifica se o card corresponde ao texto buscado
        // !term significa que se o campo estiver vazio, mostra todos
        const matchTerm = !term || name.includes(term) || desc.includes(term);

        // Verifica se o card corresponde à categoria selecionada
        const matchCat  = cat === 'todos' || cardCat === cat;

        // Mostra ou esconde o card baseado nos dois filtros
        // String vazia '' = visível | 'none' = escondido
        card.style.display = (matchTerm && matchCat) ? '' : 'none';

        // Incrementa contador se o card ficou visível
        if (matchTerm && matchCat) visible++;
    });

    // Gerencia mensagem de "nenhum resultado encontrado"
    let empty = grid ? grid.querySelector('.empty-msg') : null;

    // Cria o elemento de mensagem se ainda não existe
    if (!empty && grid) {
        empty = document.createElement('p');
        empty.className = 'empty-msg empty';
        grid.appendChild(empty);
    }

    // Exibe ou esconde a mensagem conforme o número de cards visíveis
    if (empty) empty.style.display = visible === 0 ? '' : 'none';
}

// ============================================================
// EVENT LISTENERS — Escutam eventos do usuário
// ============================================================

// Filtra ao clicar no botão "Buscar"
if (document.getElementById('searchBtn')) {
    document.getElementById('searchBtn').addEventListener('click', filterCards);
}

// Filtra em tempo real ao digitar no campo de busca
if (input)  input.addEventListener('input', filterCards);

// Filtra ao mudar a categoria selecionada
if (filter) filter.addEventListener('change', filterCards);

// ============================================================
// MENU MOBILE — Abre/fecha o menu em telas pequenas
// ============================================================
const menuBtn = document.getElementById('menuBtn');
if (menuBtn) {
    // Ao clicar no botão ☰, adiciona/remove a classe 'active' no nav
    // O CSS trata essa classe para mostrar/esconder o menu
    menuBtn.addEventListener('click', () => document.getElementById('navMenu').classList.toggle('active'));
}
