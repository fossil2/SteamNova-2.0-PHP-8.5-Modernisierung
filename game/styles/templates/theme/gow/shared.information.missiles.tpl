
{* SteamNova - Raketeninformationen *}

<div style="
    background: #101014;
    border: 1px solid #00345c;
    box-shadow: 0 0 10px rgba(0,75,135,0.65);
    padding: 10px;
    width: 100%;
    box-sizing: border-box;
    color: #d8d8d8;
">

    <div style="width: 100%; overflow-x: auto;">

        <table class="table table-dark table-sm fs-12"
               style="width: 100%; margin: 0; border-collapse: collapse;">

            <thead>
                <tr>
                    <th style="background: #10263b; color: #ffd600; text-align: left;">
                        {$LNG.in_missilestype}
                    </th>

                    <th style="background: #10263b; color: #ffd600; text-align: center;">
                        {$LNG.in_missilesamount}
                    </th>

                    <th style="background: #10263b; color: #ffd600; text-align: center;">
                        {$LNG.in_destroy}
                    </th>
                </tr>
            </thead>

            <tbody>
                <tr>
                    <td style="color: #8ecfff;">
                        {$LNG.tech.502}
                    </td>

                    <td style="color: #ffd600; text-align: center;">
                        <span id="missile_502">
                            {$MissileList.502|number}
                        </span>
                    </td>

                    <td style="text-align: center;">
                        <input
                            class="missile"
                            type="number"
                            name="missile[502]"
                            min="0"
                            step="1"
                            placeholder="0"
                            style="width: 75px; background: #09111a; color: #e5efff; border: 1px solid #005080; padding: 5px; text-align: center;"
                        >
                    </td>
                </tr>

                <tr>
                    <td style="color: #8ecfff;">
                        {$LNG.tech.503}
                    </td>

                    <td style="color: #ffd600; text-align: center;">
                        <span id="missile_503">
                            {$MissileList.503|number}
                        </span>
                    </td>

                    <td style="text-align: center;">
                        <input
                            class="missile"
                            type="number"
                            name="missile[503]"
                            min="0"
                            step="1"
                            placeholder="0"
                            style="width: 75px; background: #09111a; color: #e5efff; border: 1px solid #005080; padding: 5px; text-align: center;"
                        >
                    </td>
                </tr>

                <tr>
                    <td colspan="3" style="text-align: center; padding: 10px;">
                        <input
                            type="button"
                            value="{$LNG.in_destroy}"
                            onclick="DestroyMissiles();"
                            style="
                                background: linear-gradient(180deg, #1b3550, #102030);
                                color: #ffd600;
                                border: 1px solid #005fa3;
                                border-radius: 4px;
                                padding: 7px 18px;
                                cursor: pointer;
                            "
                        >
                    </td>
                </tr>
            </tbody>

        </table>

    </div>
</div>
