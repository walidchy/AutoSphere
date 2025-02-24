<!DOCTYPE html>
<html>
<head>
    <title>Store</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="bootstrap.min.css">
    <style>
        a {
            color: black;
            text-decoration: none;
        }
        h1 {
            text-decoration: underline;
        }
        .spinner-border {
            display: none;
        }
        * {
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
        }
        span, #l {
            color: blue;
        }        
        header {
            display: flex;
            background: black;
            justify-content: space-between;
            align-items: center;
            padding: 20px;
            color: white;
        }
        a {
            text-decoration: none;
            color: white;
        }
        ul {
            list-style: none;
            display: flex;
            gap: 2vw;
        }   header ul li {
            position: relative;
        }
        header ul li::after {
            content: '';
            position: absolute;
            width: 0%;
            height: 2px;
            background-color: white;
            left: 0;
            bottom: -5px;
            transition: 0.3s;
        }
        header ul li:hover::after {
            width: 100%;
        }
    </style>
</head>
<body>
<header>
        <h2><span>My Car</span> Store</h2>
        <nav>
            <ul>
                <li><a href="index.html" id="l">Accueil</a></li>
                <li><a href="client.php">Clients</a></li>
                <li><a href="command.php">Commands</a></li>
                <li><a href="details.php">Details</a></li>
                <li><a href="article.php">Cars</a></li>
                <li><a href="contact.html">Contact</a></li>
            </ul>
        </nav>
    </header>
    <h1>List of Clients:</h1>
    <input type="text" id="searchBar" class="form-control" placeholder="Search for clients..." onkeyup="filterTable()">
    <button class="btn btn-secondary my-3" onclick="exportTableToCSV('clients.csv')">Export to CSV</button>
    <div class="spinner-border text-primary" role="status" id="spinner">
        <span class="sr-only">Loading...</span>
    </div>
    <table border="1" class="table table-hover" id="myTable">
        <tr>
            <th>Client ID</th>
            <th>Client Name</th>
            <th>Client Address</th>
            <th>Client Phone</th>
            <th>Client Email</th>
            <th>Option</th>
        </tr>
        <?php
        require "connecter.php";
        $req = "SELECT * FROM client";
        $res = $con->query($req);
        foreach ($res->fetchAll() as $v) { ?>
        <tr>
            <td><?php echo $v["client_id"] ?></td>
            <td><?php echo $v["client_name"] ?></td>
            <td><?php echo $v["client_address"] ?></td>
            <td><?php echo $v["client_phone"] ?></td>
            <td><?php echo $v["client_email"] ?></td>
            <td>
                <button class="btn btn-danger" data-bs-toggle="tooltip" data-bs-placement="top" title="Delete Client"><a href="supp.php?client_id=<?php echo $v["client_id"] ?>">delete</a></button>
                <button class="btn btn-success" data-bs-toggle="tooltip" data-bs-placement="top" title="Edit Client"><a href="modif.php?client_id=<?php echo $v["client_id"] ?>">edit</a></button>
            </td>
        </tr>
        <?php } ?>
    </table>
    <input type="submit" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#m" value="New Client">
    <form method="post" action="ajout.php">
        <div class="modal fade" id="m" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="exampleModalLabel">Add New Client</h5>
                        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label for="clientid" class="form-label">Client ID</label>
                            <input type="text" class="form-control" id="clientid" name="client_id" required>
                            <label for="clientName" class="form-label">Client Name</label>
                            <input type="text" class="form-control" id="clientName" name="client_name" required>
                            <label for="clientAddress" class="form-label">Client Address</label>
                            <input type="text" class="form-control" id="clientAddress" name="client_address" required>
                            <label for="clientPhone" class="form-label">Client Phone</label>
                            <input type="text" class="form-control" id="clientPhone" name="client_phone" required>
                            <label for="clientEmail" class="form-label">Client Email</label>
                            <input type="email" class="form-control" id="clientEmail" name="client_email" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="reset" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" name="btn" class="btn btn-primary">Save Client</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
    <script src="bootstrap.bundle.min.js"></script>
    <script src="main.js"></script>
    <script>
        
        function filterTable() {
            let input = document.getElementById('searchBar');
            let filter = input.value.toUpperCase();
            let table = document.getElementById('myTable');
            let tr = table.getElementsByTagName('tr');
            for (let i = 1; i < tr.length; i++) {
                let td = tr[i].getElementsByTagName('td');
                let showRow = false;
                for (let j = 0; j < td.length - 1; j++) {
                    if (td[j].innerText.toUpperCase().indexOf(filter) > -1) {
                        showRow = true;
                        break;
                    }
                }
                tr[i].style.display = showRow ? '' : 'none';
            }
        }

        function exportTableToCSV(filename) {
            let csv = [];
            let rows = document.querySelectorAll("table tr");

            for (let i = 0; i < rows.length; i++) {
                let row = [], cols = rows[i].querySelectorAll("td, th");
                
                for (let j = 0; j < cols.length; j++) 
                    row.push(cols[j].innerText);

                csv.push(row.join(","));        
            }

            downloadCSV(csv.join("\n"), filename);
        }

        function downloadCSV(csv, filename) {
            let csvFile;
            let downloadLink;

          
            csvFile = new Blob([csv], {type: "text/csv"});

          
            downloadLink = document.createElement("a");

            downloadLink.download = filename;

            downloadLink.href = window.URL.createObjectURL(csvFile);

            downloadLink.style.display = "none";

            document.body.appendChild(downloadLink);

            downloadLink.click();
        }

        function showSpinner() {
            document.getElementById('spinner').style.display = 'block';
        }


        function hideSpinner() {
            document.getElementById('spinner').style.display = 'none';
        }

        document.addEventListener('DOMContentLoaded', function() {
            showSpinner();
            setTimeout(hideSpinner, 1000); 
        });
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        })
    </script>
</body>
</html>
