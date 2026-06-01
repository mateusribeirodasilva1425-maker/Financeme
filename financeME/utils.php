<?php
function getMonthName($monthNumber) {
    $months = [
        '01' => 'Janeiro',
        '02' => 'Fevereiro',
        '03' => 'Março',
        '04' => 'Abril',
        '05' => 'Maio',
        '06' => 'Junho',
        '07' => 'Julho',
        '08' => 'Agosto',
        '09' => 'Setembro',
        '10' => 'Outubro',
        '11' => 'Novembro',
        '12' => 'Dezembro',
    ];
    return $months[str_pad($monthNumber, 2, '0', STR_PAD_LEFT)] ?? 'Mês Inválido';
}

/**
 * Calcula a porcentagem de um valor em relação a uma meta.
 * @param float $value O valor atual.
 * @param float $goal A meta.
 * @return string A porcentagem formatada como string (ex: "50.00%").
 */
function percent($value, $goal) {
    if ($goal == 0) {
        return "N/A"; // Evita divisão por zero
    }
    $percentage = ($value / $goal) * 100;
    return number_format($percentage, 2, ',', '.') . "%";
}
?>
