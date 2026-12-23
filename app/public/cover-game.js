(() => {
    const game = document.querySelector('[data-cover-game]');
    const records = game?.querySelector('[data-game-records]');
    if (!records) return;
    const pool = JSON.parse(records.textContent);
    const find = name => game.querySelector('[data-game-' + name + ']');
    const image = find('image');
    const art = find('art');
    const options = find('options');
    const next = find('next');
    const album = find('album');
    const feedback = find('feedback');
    const total = Math.min(10, pool.length);
    let rounds, index, score, answered;
    let best = 0;
    try { best = Math.max(0, Number(localStorage.getItem('solodiscos-cover-best')) || 0); } catch {}
    find('best').textContent = best;

    function shuffle(values) {
        const result = [...values];
        for (let i = result.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [result[i], result[j]] = [result[j], result[i]];
        }
        return result;
    }

    function finish() {
        find('play').hidden = true;
        find('finish').hidden = false;
        find('result').textContent = score + ' de ' + total + ' portadas acertadas.';
        if (score > best) {
            best = score;
            find('best').textContent = best;
            try { localStorage.setItem('solodiscos-cover-best', String(best)); } catch {}
        }
    }

    function show() {
        if (index >= rounds.length) { finish(); return; }
        const correct = rounds[index];
        answered = false;
        art.classList.remove('is-revealed');
        image.alt = 'Portada por descubrir';
        next.hidden = true;
        album.hidden = true;
        feedback.textContent = '';
        find('round').textContent = 'Pregunta ' + (index + 1) + ' de ' + total;
        find('progress').value = index;
        options.replaceChildren();
        const alternatives = shuffle(pool.filter(record => record !== correct)).slice(0, 2);
        shuffle([correct, ...alternatives]).forEach((record, position) => {
            const button = document.createElement('button');
            button.type = 'button';
            const letter = document.createElement('span');
            letter.className = 'game-option-letter';
            letter.textContent = String.fromCharCode(65 + position);
            const text = document.createElement('span');
            text.className = 'game-option-text';
            const title = document.createElement('strong');
            title.textContent = record.title;
            const artist = document.createElement('small');
            artist.textContent = record.artist;
            text.append(title, artist);
            button.append(letter, text);
            button.dataset.correct = String(record === correct);
            button.addEventListener('click', () => {
                if (answered) return;
                answered = true;
                art.classList.add('is-revealed');
                image.alt = correct.artist + ' — ' + correct.title;
                options.querySelectorAll('button').forEach(choice => {
                    choice.disabled = true;
                    if (choice.dataset.correct === 'true') choice.classList.add('is-correct');
                });
                if (record === correct) {
                    score++;
                    feedback.textContent = '¡Correcto!';
                } else {
                    button.classList.add('is-wrong');
                    feedback.textContent = 'Era ' + correct.title + ' de ' + correct.artist + '.';
                }
                find('score').textContent = score;
                find('progress').value = index + 1;
                album.href = correct.url;
                album.hidden = false;
                next.textContent = index + 1 === total ? 'Ver resultado →' : 'Siguiente portada →';
                next.hidden = false;
                next.focus();
            });
            options.append(button);
        });
        image.src = correct.image;
    }

    image.addEventListener('error', () => {
        if (answered) return;
        feedback.textContent = 'Esta portada no pudo cargarse.';
        options.querySelectorAll('button').forEach(button => { button.disabled = true; });
        next.hidden = false;
        next.textContent = 'Saltar portada →';
    });
    next.addEventListener('click', () => { index++; show(); });
    function start() {
        rounds = shuffle(pool).slice(0, total);
        index = 0;
        score = 0;
        find('score').textContent = score;
        find('progress').max = total;
        find('finish').hidden = true;
        find('play').hidden = false;
        show();
    }
    find('replay').addEventListener('click', start);
    start();
})();
